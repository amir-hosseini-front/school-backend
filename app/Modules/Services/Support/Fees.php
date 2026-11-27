<?php

namespace App\Modules\Services\Support;

use App\Modules\Finance\Models\FeeInstallment;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Finance\Support\Billing;
use App\Modules\Structure\Models\AcademicYear;
use Illuminate\Support\Carbon;

/** ثبت هزینهٔ خدمات در شهریهٔ دانش‌آموز (ماژول مالی، در صورت وجود) */
final class Fees
{
    public static function available(): bool
    {
        return class_exists(StudentFee::class);
    }

    /** @return int|null شمارهٔ شهریهٔ ساخته‌شده */
    public static function charge(int $studentId, string $title, float $amount, int $installments = 1): ?int
    {
        if (! self::available() || $amount <= 0) {
            return null;
        }
        $fee = StudentFee::create([
            'student_id' => $studentId, 'plan_id' => null, 'academic_year_id' => AcademicYear::where('is_current', true)->value('id'),
            'title' => mb_substr($title, 0, 200), 'total_amount' => $amount, 'discount_amount' => 0, 'status' => 'open', 'created_by' => auth()->id(),
        ]);

        $count = max(1, min(12, $installments));
        $base = (int) floor($amount / $count);
        $rest = (int) round($amount - $base * $count);
        for ($i = 0; $i < $count; $i++) {
            FeeInstallment::create([
                'student_fee_id' => $fee->id, 'seq' => $i + 1, 'title' => $count > 1 ? 'قسط '.($i + 1) : 'پرداخت',
                'amount' => $base + ($i < $rest ? 1 : 0), 'due_date' => Carbon::today()->addMonthsNoOverflow($i)->toDateString(),
            ]);
        }

        return $fee->id;
    }

    /** اگر هنوز پرداختی انجام نشده، شهریه حذف و در غیر این صورت لغو می‌شود. */
    public static function cancel(?int $feeId): void
    {
        if (! $feeId || ! self::available()) {
            return;
        }
        $fee = StudentFee::find($feeId);
        if (! $fee) {
            return;
        }
        if (Billing::paidTotal($fee) <= 0) {
            $fee->installments()->delete();
            $fee->delete();
        } else {
            $fee->update(['status' => 'canceled']);
        }
    }
}
