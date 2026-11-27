<?php

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Models\FeeInstallment;
use App\Modules\Finance\Models\StudentFee;
use App\Support\Jalali;
use App\Support\Notifications\Notifier;
use Carbon\Carbon;

/** یادآوری سررسید اقساط شهریه برای والدین (پیامک در صف) */
final class FinanceNotifier
{
    /** @return int تعداد اعلان‌های صف‌شده */
    public static function remind(int $days = 3, int $overdueDays = 30): int
    {
        $today = Carbon::today();
        $from = $today->copy()->subDays($overdueDays)->toDateString();
        $to = $today->copy()->addDays($days)->toDateString();

        $installments = FeeInstallment::query()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', $from)
            ->whereDate('due_date', '<=', $to)
            ->orderBy('due_date')
            ->get()
            ->groupBy('student_fee_id');

        $count = 0;
        foreach ($installments as $feeId => $list) {
            $fee = StudentFee::with('student.guardians')->find($feeId);
            if (! $fee || $fee->status === 'canceled' || ! $fee->student) {
                continue;
            }

            $paid = Billing::paidMap($fee);
            $guardians = $fee->student->guardians
                ->filter(fn ($g) => (bool) $g->pivot->receive_sms && $g->mobile);

            if ($guardians->isEmpty()) {
                continue;
            }

            foreach ($list as $inst) {
                $remaining = (float) $inst->amount - (float) ($paid[$inst->id] ?? 0);
                if ($remaining <= 0.5) {
                    continue;
                }

                $due = Carbon::parse($inst->due_date);
                $isOverdue = $due->lt($today);
                $when = Jalali::format($due);
                $body = $isOverdue
                    ? "شهریه مدرسه: قسط «{$inst->title}» برای {$fee->student->full_name} با مبلغ ".number_format($remaining)." ریال در تاریخ {$when} سررسید شده و پرداخت نشده است."
                    : "شهریه مدرسه: قسط «{$inst->title}» برای {$fee->student->full_name} با مبلغ ".number_format($remaining)." ریال در تاریخ {$when} سررسید می‌شود.";

                foreach ($guardians as $g) {
                    $count += (int) Notifier::queue([
                        'channel' => 'sms',
                        'recipient_type' => 'guardian',
                        'recipient_id' => $g->id,
                        'recipient_name' => $g->full_name,
                        'recipient_mobile' => $g->mobile,
                        'subject' => 'یادآوری شهریه',
                        'body' => $body,
                        'topic' => 'finance',
                        'dedupe_key' => "fin:{$inst->id}:{$g->id}:{$today->toDateString()}",
                    ]);
                }
            }
        }

        return $count;
    }
}
