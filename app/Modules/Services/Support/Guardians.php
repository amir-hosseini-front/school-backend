<?php

namespace App\Modules\Services\Support;

use App\Modules\Students\Models\Student;
use App\Support\Notifications\Notifier;

/** پیام کوتاه به اولیای یک دانش‌آموز (از طریق صف اعلان) */
final class Guardians
{
    public static function notify(Student $student, string $subject, string $body, string $topic, string $dedupe): int
    {
        $count = 0;
        foreach ($student->guardians()->wherePivot('receive_sms', true)->whereNotNull('mobile')->get() as $g) {
            $count += (int) Notifier::queue([
                'channel' => 'sms', 'recipient_type' => 'guardian', 'recipient_id' => $g->id, 'recipient_name' => $g->full_name,
                'recipient_mobile' => $g->mobile, 'subject' => $subject, 'body' => $body, 'topic' => $topic, 'dedupe_key' => $dedupe.':'.$g->id,
            ]);
        }

        return $count;
    }
}
