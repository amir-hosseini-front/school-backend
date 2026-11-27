<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Finance\Support\Billing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ثبت و پیگیری پرداخت‌ها و رسیدها */
class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Payment::with(['student:id,first_name,last_name,student_code', 'fee:id,title']);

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
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_no', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($s) use ($search) {
                        $s->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('student_code', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('paid_at')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_fee_id' => ['required', 'integer', Rule::exists('student_fees', 'id')],
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $fee = StudentFee::findOrFail($data['student_fee_id']);

        $result = Billing::registerPayment(
            $fee,
            (float) $data['amount'],
            $data['method'],
            $data['reference'] ?? null,
            $data['note'] ?? null,
            isset($data['paid_at']) ? \Carbon\Carbon::parse($data['paid_at']) : null,
            auth()->id(),
        );

        return response()->json([
            'payment' => Billing::paymentPayload($result['payment']),
            'fee' => Billing::feePayload($fee->fresh(), true),
        ], 201);
    }

    public function refund(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);
        $payment = Payment::findOrFail($id);

        Billing::refund($payment, $data['note'] ?? null, auth()->id());

        return response()->json([
            'payment' => Billing::paymentPayload($payment->fresh()),
            'fee' => $payment->student_fee_id ? Billing::feePayload(StudentFee::find($payment->student_fee_id), true) : null,
        ]);
    }

    /** اطلاعات رسید برای چاپ (مدیر یا صاحب پرداخت) */
    public function receipt(int $id): JsonResponse
    {
        $payment = Payment::with(['student:id,first_name,last_name,student_code', 'fee:id,title'])->findOrFail($id);

        return response()->json($this->receiptPayload($payment));
    }

    public function receiptPayload(Payment $payment): array
    {
        $school = School::find($payment->school_id);

        return [
            'receipt_no' => $payment->receipt_no,
            'amount' => (float) $payment->amount,
            'method' => $payment->method,
            'reference' => $payment->reference,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'status' => $payment->status,
            'note' => $payment->note,
            'student' => [
                'full_name' => $payment->student?->full_name,
                'student_code' => $payment->student?->student_code,
            ],
            'fee' => $payment->fee?->title,
            'school' => $school?->only(['id', 'name']),
        ];
    }
}
