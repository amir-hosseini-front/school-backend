<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Finance\Support\Billing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** شهریه دانش‌آموزان: فهرست بدهی، جزئیات اقساط، تخفیف و لغو */
class FeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $paidSub = Payment::query()
            ->where('status', 'completed')
            ->groupBy('student_fee_id')
            ->selectRaw('student_fee_id, SUM(amount) as total');

        $query = StudentFee::query()
            ->with(['student:id,first_name,last_name,student_code,current_classroom_id', 'plan:id,title'])
            ->leftJoinSub($paidSub, 'pp', 'pp.student_fee_id', '=', 'student_fees.id')
            ->select('student_fees.*', DB::raw('COALESCE(pp.total, 0) as paid_total'));

        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('student', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('student_code', 'like', "%{$search}%");
            });
        }

        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->query('plan_id'));
        }
        if ($request->filled('classroom_id')) {
            $query->whereHas('student', fn ($q) => $q->where('current_classroom_id', $request->query('classroom_id')));
        }

        $status = (string) $request->query('status', '');
        if ($status === 'canceled') {
            $query->where('student_fees.status', 'canceled');
        } elseif ($status === 'settled') {
            $query->where('student_fees.status', '!=', 'canceled')
                ->whereRaw('student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0) <= 0.5');
        } elseif ($status === 'open' || $request->boolean('debt')) {
            $query->where('student_fees.status', '!=', 'canceled')
                ->whereRaw('student_fees.total_amount - student_fees.discount_amount - COALESCE(pp.total, 0) > 0.5');
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $page = $query->orderByDesc('student_fees.id')->paginate($perPage);

        $page->getCollection()->transform(function (StudentFee $fee) {
            $paid = (float) ($fee->paid_total ?? 0);
            $payable = $fee->payable();

            return [
                'id' => $fee->id,
                'title' => $fee->title,
                'student' => [
                    'id' => $fee->student?->id,
                    'full_name' => $fee->student?->full_name,
                    'student_code' => $fee->student?->student_code,
                ],
                'plan' => $fee->plan ? ['id' => $fee->plan->id, 'title' => $fee->plan->title] : null,
                'total_amount' => (float) $fee->total_amount,
                'discount_amount' => (float) $fee->discount_amount,
                'payable' => $payable,
                'paid' => $paid,
                'balance' => max(0, $payable - $paid),
                'status' => $fee->status === 'canceled' ? 'canceled' : ($payable - $paid <= 0.5 && $payable > 0 ? 'settled' : 'open'),
            ];
        });

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $fee = StudentFee::with(['student:id,first_name,last_name,student_code', 'plan:id,title'])->findOrFail($id);

        return response()->json(Billing::feePayload($fee, true));
    }

    public function discount(Request $request, int $id): JsonResponse
    {
        $fee = StudentFee::findOrFail($id);
        $data = $request->validate([
            'discount_amount' => ['required', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:300'],
        ]);

        Billing::applyDiscount($fee, (float) $data['discount_amount'], $data['discount_reason'] ?? null);

        return response()->json(Billing::feePayload($fee->fresh(), true));
    }

    public function cancel(int $id): JsonResponse
    {
        $fee = StudentFee::findOrFail($id);
        abort_if(Billing::paidTotal($fee) > 0.5, 422, 'برای شهریه پرداخت‌شده نمی‌توان لغو کرد؛ ابتدا پرداخت را برگشت بزنید.');

        $fee->update(['status' => 'canceled']);

        return response()->json(['id' => $fee->id, 'status' => 'canceled']);
    }
}
