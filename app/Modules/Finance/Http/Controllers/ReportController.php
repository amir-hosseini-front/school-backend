<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\StudentFee;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** گزارش‌های مالی: درآمد، هزینه، مانده مطالبات و بدهکاران */
class ReportController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : Carbon::today()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : Carbon::today()->endOfDay();

        $income = (float) Payment::where('status', 'completed')->whereBetween('paid_at', [$from, $to])->sum('amount');
        $expenses = (float) Expense::whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])->sum('amount');

        $byMethod = Payment::where('status', 'completed')
            ->whereBetween('paid_at', [$from, $to])
            ->groupBy('method')
            ->selectRaw('method, SUM(amount) as total, COUNT(*) as cnt')
            ->get();

        $byCategory = Expense::whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('category')
            ->selectRaw('category, SUM(amount) as total')
            ->get();

        [$outstanding, $debtors] = $this->debtTotals();

        // روند ۶ ماه گذشته
        $series = [];
        for ($i = 5; $i >= 0; $i--) {
            $mStart = Carbon::today()->subMonthsNoOverflow($i)->startOfMonth();
            $mEnd = $mStart->copy()->endOfMonth();
            $series[] = [
                'month' => $mStart->format('Y-m'),
                'income' => (float) Payment::where('status', 'completed')->whereBetween('paid_at', [$mStart, $mEnd])->sum('amount'),
                'expense' => (float) Expense::whereBetween('spent_on', [$mStart->toDateString(), $mEnd->toDateString()])->sum('amount'),
            ];
        }

        return response()->json([
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'income' => $income,
            'expenses' => $expenses,
            'net' => $income - $expenses,
            'outstanding' => $outstanding,
            'debtors' => $debtors,
            'by_method' => $byMethod,
            'by_category' => $byCategory,
            'series' => $series,
            'top_debtors' => $this->topDebtors(10),
        ]);
    }

    /** فهرست بدهکاران با مانده حساب */
    public function outstanding(Request $request): JsonResponse
    {
        $paidSub = Payment::query()
            ->where('status', 'completed')
            ->groupBy('student_fee_id')
            ->selectRaw('student_fee_id, SUM(amount) as total');

        $rows = StudentFee::query()
            ->with('student:id,first_name,last_name,student_code')
            ->leftJoinSub($paidSub, 'pp', 'pp.student_fee_id', '=', 'student_fees.id')
            ->select('student_fees.*', DB::raw('COALESCE(pp.total, 0) as paid_total'))
            ->where('student_fees.status', '!=', 'canceled')
            ->whereRaw('student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0) > 0.5')
            ->orderByRaw('student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0) DESC')
            ->limit(min(max((int) $request->query('limit', 100), 1), 300))
            ->get()
            ->map(fn (StudentFee $f) => [
                'fee_id' => $f->id,
                'student' => [
                    'id' => $f->student?->id,
                    'full_name' => $f->student?->full_name,
                    'student_code' => $f->student?->student_code,
                ],
                'title' => $f->title,
                'payable' => $f->payable(),
                'paid' => (float) $f->paid_total,
                'balance' => max(0, $f->payable() - (float) $f->paid_total),
            ]);

        return response()->json(['data' => $rows]);
    }

    /** @return array{0: float, 1: int} */
    private function debtTotals(): array
    {
        $paidSub = Payment::query()
            ->where('status', 'completed')
            ->groupBy('student_fee_id')
            ->selectRaw('student_fee_id, SUM(amount) as total');

        $row = DB::table('student_fees')
            ->leftJoinSub($paidSub, 'pp', 'pp.student_fee_id', '=', 'student_fees.id')
            ->where('student_fees.status', '!=', 'canceled')
            ->selectRaw('SUM(GREATEST(student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0), 0)) as debt')
            ->selectRaw('SUM(CASE WHEN student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0) > 0.5 THEN 1 ELSE 0 END) as cnt')
            ->first();

        return [(float) ($row->debt ?? 0), (int) ($row->cnt ?? 0)];
    }

    /** @return array<int, array<string, mixed>> */
    private function topDebtors(int $limit): array
    {
        $paidSub = Payment::query()
            ->where('status', 'completed')
            ->groupBy('student_fee_id')
            ->selectRaw('student_fee_id, SUM(amount) as total');

        return DB::table('student_fees')
            ->join('students', 'students.id', '=', 'student_fees.student_id')
            ->leftJoinSub($paidSub, 'pp', 'pp.student_fee_id', '=', 'student_fees.id')
            ->where('student_fees.status', '!=', 'canceled')
            ->groupBy('students.id', 'students.first_name', 'students.last_name', 'students.student_code')
            ->selectRaw('students.id, students.first_name, students.last_name, students.student_code')
            ->selectRaw('SUM(GREATEST(student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0), 0)) as debt')
            ->havingRaw('debt > 0.5')
            ->orderByDesc('debt')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'student' => ['id' => $r->id, 'full_name' => trim($r->first_name.' '.$r->last_name), 'student_code' => $r->student_code],
                'debt' => (float) $r->debt,
            ])
            ->all();
    }
}
