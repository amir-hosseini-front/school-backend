<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Finance\Support\Billing;
use App\Modules\Finance\Support\FinanceAccess;
use App\Modules\Finance\Support\Gateways\GatewayManager;
use App\Modules\Portal\Support\PortalData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** شهریه از دید والدین/دانش‌آموز: مانده، اقساط، پرداخت آنلاین و رسید */
class MyFinanceController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $students = FinanceAccess::students();
        abort_if($students->isEmpty(), 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        $student = FinanceAccess::requireStudent($request->query('student_id'));

        $fees = StudentFee::with(['plan:id,title'])
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->get()
            ->map(fn (StudentFee $f) => Billing::feePayload($f, false));

        $payments = Payment::where('student_id', $student->id)
            ->orderByDesc('paid_at')
            ->limit(100)
            ->get()
            ->map(fn (Payment $p) => Billing::paymentPayload($p));

        $payable = collect($fees)->reject(fn ($f) => $f['status'] === 'canceled')->sum('payable');
        $paid = collect($fees)->reject(fn ($f) => $f['status'] === 'canceled')->sum('paid');
        $overdue = collect($fees)->flatMap(fn ($f) => $f['installments'])->where('status', 'overdue')->count();
        $next = collect($fees)
            ->flatMap(fn ($f) => $f['installments'])
            ->where('remaining', '>', 0)
            ->sortBy('due_date')
            ->first();

        return response()->json([
            'students' => PortalData::studentsPayload($students),
            'student' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'student_code' => $student->student_code,
                'classroom' => $student->classroom?->name,
            ],
            'summary' => [
                'payable' => (float) $payable,
                'paid' => (float) $paid,
                'balance' => max(0, (float) $payable - (float) $paid),
                'overdue_count' => $overdue,
                'next_due' => $next['due_date'] ?? null,
                'next_amount' => $next['remaining'] ?? null,
            ],
            'fees' => $fees,
            'payments' => $payments,
        ]);
    }

    /** پرداخت آنلاین (درگاه شبیه‌سازی‌شده): ثبت پرداخت و صدور رسید */
    public function pay(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_fee_id' => ['required', 'integer', Rule::exists('student_fees', 'id')],
            'amount' => ['required', 'numeric', 'min:1'],
            'gateway' => ['nullable', Rule::in(['simulated'])],
        ]);

        $fee = StudentFee::with('student')->findOrFail($data['student_fee_id']);
        abort_unless(FinanceAccess::canAccess($fee->student), 403, 'این شهریه مربوط به دانش‌آموز شما نیست.');

        $result = Billing::registerPayment(
            $fee,
            (float) $data['amount'],
            'online',
            'SIM-'.strtoupper(substr(uniqid(), -10)),
            'پرداخت آنلاین (درگاه شبیه‌سازی‌شده)',
            null,
            auth()->id(),
        );

        return response()->json([
            'payment' => Billing::paymentPayload($result['payment']),
            'fee' => Billing::feePayload($fee->fresh(), true),
        ], 201);
    }

    public function receipt(int $id): JsonResponse
    {
        $payment = Payment::with(['student:id,first_name,last_name,student_code', 'fee:id,title'])->findOrFail($id);
        abort_unless(FinanceAccess::canAccess($payment->student), 403);

        return response()->json(app(PaymentController::class)->receiptPayload($payment));
    }

    /**
     * شروع پرداخت آنلاین از طریق درگاه: ساخت پرداخت در انتظار و برگرداندن آدرس درگاه.
     * درایور با PAYMENT_DRIVER انتخاب می‌شود (simulated | zarinpal).
     */
    public function init(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_fee_id' => ['required', 'integer', Rule::exists('student_fees', 'id')],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $fee = StudentFee::with('student')->findOrFail($data['student_fee_id']);
        abort_unless(FinanceAccess::canAccess($fee->student), 403, 'این شهریه مربوط به دانش‌آموز شما نیست.');

        Billing::assertPayable($fee, (float) $data['amount']);

        $gateway = GatewayManager::driver();
        $callback = url('/api/v1/finance/pay/callback');
        $description = 'شهریه '.$fee->title.' - '.$fee->student?->full_name;

        try {
            $started = $gateway->request((int) round((float) $data['amount']), $description, $callback, $fee->student?->mobile);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'شروع پرداخت انجام نشد: '.$e->getMessage(),
                'driver' => $gateway->name(),
            ], 422);
        }

        $payment = Billing::createPending($fee, (float) $data['amount'], $gateway->name(), $started['authority'], auth()->id());

        return response()->json([
            'payment_id' => $payment->id,
            'authority' => $started['authority'],
            'redirect_url' => $started['redirect_url'],
            'driver' => $gateway->name(),
        ], 201);
    }
}
