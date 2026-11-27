<?php

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Models\FeeInstallment;
use App\Modules\Finance\Models\FeePlan;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentAllocation;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** محاسبات شهریه: اقساط، مانده، تخصیص پرداخت و رسید */
final class Billing
{
    /** مبلغ پرداخت‌شده هر قسط (فقط پرداخت‌های معتبر) @return array<int, float> */
    public static function paidMap(StudentFee $fee): array
    {
        $ids = $fee->installments()->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        return PaymentAllocation::query()
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('payments.status', 'completed')
            ->whereIn('payment_allocations.installment_id', $ids)
            ->groupBy('payment_allocations.installment_id')
            ->pluck(DB::raw('SUM(payment_allocations.amount) as total'), 'payment_allocations.installment_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    public static function paidTotal(StudentFee $fee): float
    {
        return (float) Payment::where('student_fee_id', $fee->id)->where('status', 'completed')->sum('amount');
    }

    /** @return array<string, mixed> */
    public static function feePayload(StudentFee $fee, bool $withPayments = false): array
    {
        $fee->loadMissing(['student:id,first_name,last_name,student_code,current_classroom_id', 'plan:id,title']);
        $paid = self::paidMap($fee);
        $payable = $fee->payable();

        $installments = $fee->installments()->get()->map(function (FeeInstallment $i) use ($paid) {
            $p = (float) ($paid[$i->id] ?? 0);
            $remaining = max(0, (float) $i->amount - $p);
            $status = $remaining <= 0.5 ? 'paid' : ($p > 0 ? 'partial' : 'pending');
            if ($status !== 'paid' && $i->due_date && $i->due_date->lt(Carbon::today())) {
                $status = 'overdue';
            }

            return [
                'id' => $i->id,
                'seq' => $i->seq,
                'title' => $i->title,
                'amount' => (float) $i->amount,
                'paid' => $p,
                'remaining' => $remaining,
                'due_date' => $i->due_date?->format('Y-m-d'),
                'status' => $status,
            ];
        })->values()->all();

        $paidSum = array_sum(array_column($installments, 'paid'));
        $balance = max(0, $payable - $paidSum);

        $data = [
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
            'discount_reason' => $fee->discount_reason,
            'payable' => $payable,
            'paid' => $paidSum,
            'balance' => $balance,
            'status' => $fee->status === 'canceled' ? 'canceled' : ($balance <= 0.5 && $payable > 0 ? 'settled' : 'open'),
            'installments' => $installments,
            'next_due' => ($next = collect($installments)->first(fn ($i) => $i['remaining'] > 0.5)) ? $next['due_date'] : null,
        ];

        if ($withPayments) {
            $data['payments'] = Payment::where('student_fee_id', $fee->id)
                ->orderByDesc('paid_at')
                ->get()
                ->map(fn (Payment $p) => self::paymentPayload($p))
                ->values()
                ->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function paymentPayload(Payment $p): array
    {
        return [
            'id' => $p->id,
            'amount' => (float) $p->amount,
            'method' => $p->method,
            'reference' => $p->reference,
            'receipt_no' => $p->receipt_no,
            'paid_at' => $p->paid_at?->toIso8601String(),
            'status' => $p->status,
            'note' => $p->note,
            'refunded_at' => $p->refunded_at?->toIso8601String(),
        ];
    }

    /** شماره رسید یکتا برای مدرسه */
    public static function receiptNo(int $schoolId): string
    {
        $base = (int) Payment::withoutGlobalScopes()->where('school_id', $schoolId)->count();
        $n = $base + 1;
        do {
            $no = 'RC-'.str_pad((string) $n++, 6, '0', STR_PAD_LEFT);
        } while (Payment::withoutGlobalScopes()->where('school_id', $schoolId)->where('receipt_no', $no)->exists());

        return $no;
    }

    /**
     * ثبت پرداخت: ساخت رسید، تخصیص به اقساط (به ترتیب سررسید) و جلوگیری از پرداخت بیشتر از بدهی.
     *
     * @return array{payment: Payment, allocations: int}
     */
    public static function registerPayment(StudentFee $fee, float $amount, string $method, ?string $reference, ?string $note, ?Carbon $paidAt = null, ?int $userId = null): array
    {
        $amount = round($amount);
        $payable = $fee->payable();
        $paid = self::paidTotal($fee);
        $balance = $payable - $paid;

        if ($fee->status === 'canceled') {
            throw ValidationException::withMessages(['amount' => ['این شهریه لغو شده است.']]);
        }
        if ($balance <= 0.5) {
            throw ValidationException::withMessages(['amount' => ['بدهی این شهریه تسویه شده است.']]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['مبلغ پرداخت باید بیشتر از صفر باشد.']]);
        }
        if ($amount > $balance + 0.5) {
            throw ValidationException::withMessages(['amount' => ['مبلغ پرداخت بیشتر از بدهی ('.number_format($balance).' ریال) است.']]);
        }

        $payment = DB::transaction(function () use ($fee, $amount, $method, $reference, $note, $paidAt, $userId) {
            $p = new Payment();
            $p->forceFill([
                'school_id' => $fee->school_id,
                'student_id' => $fee->student_id,
                'student_fee_id' => $fee->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'receipt_no' => self::receiptNo((int) $fee->school_id),
                'paid_at' => $paidAt ?? now(),
                'status' => 'completed',
                'note' => $note,
                'created_by' => $userId,
            ])->save();

            self::allocate($p, $fee, $amount);

            return $p;
        });

        return ['payment' => $payment, 'allocations' => $payment->allocations()->count()];
    }

    /** تخصیص مبلغ پرداخت به اقساط باقی‌مانده، به ترتیب سررسید */
    public static function allocate(Payment $payment, StudentFee $fee, float $amount): void
    {
        $remaining = $amount;
        $paid = self::paidMap($fee);

        foreach ($fee->installments()->get() as $i) {
            if ($remaining <= 0.5) {
                break;
            }
            $left = (float) $i->amount - (float) ($paid[$i->id] ?? 0);
            if ($left <= 0.5) {
                continue;
            }
            $take = min($left, $remaining);
            PaymentAllocation::create([
                'payment_id' => $payment->id,
                'installment_id' => $i->id,
                'amount' => round($take),
            ]);
            $remaining -= $take;
        }

        if ($remaining > 0.5) {
            throw ValidationException::withMessages(['amount' => ['مبلغ قابل تخصیص به اقساط باقی نمانده است.']]);
        }
    }

    /** بازگرداندن کامل یک پرداخت (فقط اگر پرداخت انجام شده باشد) */
    public static function refund(Payment $payment, ?string $note, ?int $userId = null): Payment
    {
        abort_unless($payment->status === 'completed', 422, 'این پرداخت قبلاً برگشت خورده است.');

        $payment->forceFill([
            'status' => 'refunded',
            'refunded_at' => now(),
            'refund_note' => $note,
        ])->save();

        return $payment->fresh();
    }

    /** ساخت اقساط یک شهریه با تقسیم مساوی مبلغ قابل پرداخت */
    public static function generateInstallments(StudentFee $fee, ?Carbon $firstDue = null): void
    {
        $fee->installments()->delete();

        $plan = $fee->plan;
        $count = max(1, min(24, (int) ($plan?->installment_count ?? 4)));
        $payable = $fee->payable();
        $base = (int) floor($payable / $count);
        $remainder = (int) round($payable - ($base * $count));
        $first = $firstDue ?? ($plan?->first_due_date ? Carbon::parse($plan->first_due_date) : Carbon::today());

        for ($i = 0; $i < $count; $i++) {
            $amount = $base + ($i < $remainder ? 1 : 0);
            FeeInstallment::create([
                'school_id' => $fee->school_id,
                'student_fee_id' => $fee->id,
                'seq' => $i + 1,
                'title' => 'قسط '.($i + 1),
                'amount' => $amount,
                'due_date' => $first->copy()->addMonthsNoOverflow($i)->toDateString(),
            ]);
        }
    }

    /** تغییر تخفیف (فقط پیش از هر پرداخت) و بازتولید اقساط */
    public static function applyDiscount(StudentFee $fee, float $discount, ?string $reason): StudentFee
    {
        $discount = round($discount);
        abort_if($discount < 0, 422, 'مبلغ تخفیف نمی‌تواند منفی باشد.');
        abort_if($discount > (float) $fee->total_amount, 422, 'تخفیف بیشتر از مبلغ کل شهریه است.');

        $paid = self::paidTotal($fee);
        if ($paid > 0.5) {
            abort(422, 'پس از ثبت پرداخت، تغییر تخفیف ممکن نیست. در صورت نیاز پرداخت را برگشت بزنید.');
        }

        $fee->forceFill([
            'discount_amount' => $discount,
            'discount_reason' => $reason,
        ])->save();

        if ($paid <= 0.5) {
            self::generateInstallments($fee->fresh());
        }

        return $fee->fresh();
    }

    /**
     * نمونه‌سازی شهریه برای دانش‌آموزان یک تعرفه.
     *
     * @param  array<int, int>  $studentIds
     * @return array{created:int, skipped:int}
     */
    public static function assignPlan(FeePlan $plan, array $studentIds): array
    {
        $total = (float) $plan->items()->sum('amount');
        $created = 0;
        $skipped = 0;

        foreach (array_unique(array_map('intval', $studentIds)) as $sid) {
            $student = Student::find($sid);
            if (! $student) {
                $skipped++;
                continue;
            }

            $exists = StudentFee::withoutGlobalScopes()
                ->where('student_id', $student->id)
                ->where('plan_id', $plan->id)
                ->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            $fee = new StudentFee();
            $fee->forceFill([
                'school_id' => $plan->school_id,
                'student_id' => $student->id,
                'plan_id' => $plan->id,
                'academic_year_id' => $plan->academic_year_id,
                'title' => $plan->title,
                'total_amount' => $total,
                'discount_amount' => 0,
                'status' => 'open',
                'created_by' => auth()->id(),
            ])->save();

            self::generateInstallments($fee);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    // ---------- پرداخت آنلاین (درگاه) ----------

    /** بررسی امکان پرداخت مبلغ از این شهریه */
    public static function assertPayable(StudentFee $fee, float $amount): void
    {
        if ($fee->status === 'canceled') {
            throw ValidationException::withMessages(['amount' => ['این شهریه لغو شده است.']]);
        }

        $balance = $fee->payable() - self::paidTotal($fee);
        if ($balance <= 0.5) {
            throw ValidationException::withMessages(['amount' => ['بدهی این شهریه تسویه شده است.']]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['مبلغ پرداخت باید بیشتر از صفر باشد.']]);
        }
        if ($amount > $balance + 0.5) {
            throw ValidationException::withMessages(['amount' => ['مبلغ پرداخت بیشتر از بدهی ('.number_format($balance).' ریال) است.']]);
        }
    }

    /** ساخت پرداخت در انتظار (پیش از رفتن به درگاه) */
    public static function createPending(StudentFee $fee, float $amount, string $gateway, string $authority, ?int $userId = null): Payment
    {
        self::assertPayable($fee, $amount);

        $payment = new Payment();
        $payment->forceFill([
            'school_id' => $fee->school_id,
            'student_id' => $fee->student_id,
            'student_fee_id' => $fee->id,
            'amount' => round($amount),
            'method' => 'online',
            'authority' => $authority,
            'gateway' => $gateway,
            'receipt_no' => self::receiptNo((int) $fee->school_id),
            'paid_at' => now(),
            'status' => 'pending',
            'created_by' => $userId,
        ])->save();

        return $payment;
    }

    /** نهایی‌کردن پرداخت پس از تأیید درگاه (تخصیص به اقساط + رسید) */
    public static function completePending(Payment $payment, ?string $gatewayRef = null): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayRef) {
            $p = Payment::withoutGlobalScopes()->whereKey($payment->id)->lockForUpdate()->first();
            if (! $p || $p->status !== 'pending') {
                return $p ?? $payment;
            }

            $fee = StudentFee::withoutGlobalScopes()->findOrFail($p->student_fee_id);
            self::assertPayable($fee, (float) $p->amount);
            self::allocate($p, $fee, (float) $p->amount);

            $p->forceFill([
                'status' => 'completed',
                'paid_at' => now(),
                'gateway_ref' => $gatewayRef,
            ])->save();

            return $p->fresh();
        });
    }

    /** علامت‌زدن پرداخت ناموفق/لغوشده */
    public static function failPending(Payment $payment, string $reason): void
    {
        if ($payment->status !== 'pending') {
            return;
        }

        $payment->forceFill(['status' => 'failed', 'failure_reason' => mb_substr($reason, 0, 300)])->save();
    }

    /** یافتن پرداخت در انتظار با شناسه درگاه */
    public static function findByAuthority(string $authority): ?Payment
    {
        return Payment::withoutGlobalScopes()->where('authority', $authority)->first();
    }
}
