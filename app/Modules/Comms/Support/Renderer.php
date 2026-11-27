<?php

namespace App\Modules\Comms\Support;

use App\Support\Jalali;
use Carbon\Carbon;

/** جای‌گذاری متغیرهای قالب پیام: {recipient_name} {student_name} {school} {date} */
final class Renderer
{
    public const PLACEHOLDERS = ['{recipient_name}', '{student_name}', '{school}', '{date}'];

    public static function render(string $text, array $recipient, string $schoolName): string
    {
        return strtr($text, [
            '{recipient_name}' => (string) ($recipient['name'] ?? ''),
            '{student_name}' => implode('، ', $recipient['students'] ?? []),
            '{school}' => $schoolName,
            '{date}' => Jalali::format(Carbon::now()),
        ]);
    }
}
