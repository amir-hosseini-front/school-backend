<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\StudentFee;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** خروجی CSV (سازگار با Excel) برای شهریه، پرداخت، هزینه و گزارش مالی */
class ExportController extends Controller
{
    public function fees(Request $request): StreamedResponse
    {
        $paidSub = Payment::query()
            ->where('status', 'completed')
            ->groupBy('student_fee_id')
            ->selectRaw('student_fee_id, SUM(amount) as total');

        $query = StudentFee::query()
            ->with(['student:id,first_name,last_name,student_code', 'plan:id,title'])
            ->leftJoinSub($paidSub, 'pp', 'pp.student_fee_id', '=', 'student_fees.id')
            ->select('student_fees.*', DB::raw('COALESCE(pp.total, 0) as paid_total'))
            ->orderBy('student_fees.id');

        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->query('plan_id'));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('student', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_code', 'like', "%{$search}%");
            });
        }

        return $this->csv('finance-fees-'.now()->format('Ymd').'.csv', [
            'ردیف', 'دانش‌آموز', 'کد دانش‌آموزی', 'عنوان شهریه', 'کل', 'تخفیف', 'قابل پرداخت', 'پرداخت‌شده', 'مانده', 'وضعیت',
        ], $query->get()->values()->map(function (StudentFee $fee, $i) {
            $payable = $fee->payable();
            $paid = (float) $fee->paid_total;

            return [
                $i + 1,
                $fee->student?->full_name,
                $fee->student?->student_code,
                $fee->title,
                (int) $fee->total_amount,
                (int) $fee->discount_amount,
                (int) $payable,
                (int) $paid,
                (int) max(0, $payable - $paid),
                $fee->status === 'canceled' ? 'لغو‌شده' : ($payable - $paid <= 0.5 && $payable > 0 ? 'تسویه‌شده' : 'بدهکار'),
            ];
        }));
    }

    public function payments(Request $request): StreamedResponse
    {
        $query = Payment::with(['student:id,first_name,last_name,student_code', 'fee:id,title'])->orderBy('id');

        if ($request->filled('from')) {
            $query->whereDate('paid_at', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('paid_at', '<=', $request->query('to'));
        }
        if ($request->filled('method')) {
            $query->where('method', $request->query('method'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $methods = ['cash' => 'نقدی', 'pos' => 'کارت‌خوان', 'online' => 'آنلاین', 'other' => 'سایر'];

        return $this->csv('finance-payments-'.now()->format('Ymd').'.csv', [
            'ردیف', 'شماره رسید', 'دانش‌آموز', 'کد دانش‌آموزی', 'بابت', 'مبلغ', 'روش', 'وضعیت', 'تاریخ پرداخت', 'پیگیری درگاه',
        ], $query->get()->values()->map(function (Payment $p, $i) use ($methods) {
            return [
                $i + 1,
                $p->receipt_no,
                $p->student?->full_name,
                $p->student?->student_code,
                $p->fee?->title ?? '—',
                (int) $p->amount,
                $methods[$p->method] ?? $p->method,
                $p->status === 'completed' ? 'ثبت‌شده' : ($p->status === 'refunded' ? 'برگشت‌خورده' : 'ناموفق'),
                $p->paid_at?->format('Y-m-d H:i'),
                $p->gateway_ref ?? $p->reference,
            ];
        }));
    }

    public function expenses(Request $request): StreamedResponse
    {
        $query = Expense::orderBy('spent_on');

        if ($request->filled('from')) {
            $query->whereDate('spent_on', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('spent_on', '<=', $request->query('to'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        $labels = ['rent' => 'اجاره', 'salary' => 'حقوق', 'maintenance' => 'تعمیر و نگهداری', 'supplies' => 'ملزومات', 'transport' => 'حمل و نقل', 'other' => 'سایر'];

        return $this->csv('finance-expenses-'.now()->format('Ymd').'.csv', [
            'ردیف', 'عنوان', 'دسته', 'مبلغ', 'تاریخ', 'توضیح',
        ], $query->get()->values()->map(fn (Expense $e, $i) => [
            $i + 1, $e->title, $labels[$e->category] ?? $e->category, (int) $e->amount, $e->spent_on?->format('Y-m-d'), $e->note,
        ]));
    }

    public function outstanding(): StreamedResponse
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
            ->orderByDesc(DB::raw('student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0)'))
            ->get()
            ->values();

        return $this->csv('finance-outstanding-'.now()->format('Ymd').'.csv', [
            'ردیف', 'دانش‌آموز', 'کد دانش‌آموزی', 'عنوان', 'قابل پرداخت', 'پرداخت‌شده', 'مانده',
        ], $rows->map(fn (StudentFee $f, $i) => [
            $i + 1,
            $f->student?->full_name,
            $f->student?->student_code,
            $f->title,
            (int) $f->payable(),
            (int) $f->paid_total,
            (int) max(0, $f->payable() - (float) $f->paid_total),
        ]));
    }

    /** خلاصه گزارش مالی (چند بخش در یک فایل) */
    public function report(Request $request): StreamedResponse
    {
        $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : Carbon::today()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : Carbon::today()->endOfDay();

        $income = (float) Payment::where('status', 'completed')->whereBetween('paid_at', [$from, $to])->sum('amount');
        $expenses = (float) Expense::whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])->sum('amount');
        $byMethod = Payment::where('status', 'completed')->whereBetween('paid_at', [$from, $to])
            ->groupBy('method')->selectRaw('method, SUM(amount) t')->pluck('t', 'method');
        $byCategory = Expense::whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('category')->selectRaw('category, SUM(amount) t')->pluck('t', 'category');

        $methods = ['cash' => 'نقدی', 'pos' => 'کارت‌خوان', 'online' => 'آنلاین', 'other' => 'سایر'];
        $cats = ['rent' => 'اجاره', 'salary' => 'حقوق', 'maintenance' => 'تعمیر و نگهداری', 'supplies' => 'ملزومات', 'transport' => 'حمل و نقل', 'other' => 'سایر'];

        return response()->streamDownload(function () use ($from, $to, $income, $expenses, $byMethod, $byCategory, $methods, $cats) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['گزارش مالی مدرسه']);
            fputcsv($out, ['از تاریخ', $from->toDateString(), 'تا تاریخ', $to->toDateString()]);
            fputcsv($out, []);
            fputcsv($out, ['درآمد', (int) $income]);
            fputcsv($out, ['هزینه', (int) $expenses]);
            fputcsv($out, ['خالص', (int) ($income - $expenses)]);
            fputcsv($out, []);
            fputcsv($out, ['درآمد به تفکیک روش']);
            fputcsv($out, ['روش', 'مبلغ']);
            foreach ($byMethod as $m => $total) {
                fputcsv($out, [$methods[$m] ?? $m, (int) $total]);
            }
            fputcsv($out, []);
            fputcsv($out, ['هزینه به تفکیک دسته']);
            fputcsv($out, ['دسته', 'مبلغ']);
            foreach ($byCategory as $c => $total) {
                fputcsv($out, [$cats[$c] ?? $c, (int) $total]);
            }

            fclose($out);
        }, 'finance-report-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------- ابزار ----------

    private function csv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            // BOM برای نمایش صحیح فارسی در Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => $v ?? '—', $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
