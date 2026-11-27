<?php

namespace App\Modules\Portal\Support;

use App\Models\User;
use App\Modules\Portal\Models\NotificationPref;
use Illuminate\Support\Facades\DB;

/**
 * تنظیمات اعلان کاربر (دسته × کانال). پیش‌فرض‌ها: درون‌برنامه و پیامک روشن، ایمیل خاموش؛
 * ماژول ارتباطات پیش از ارسال هر کانال، این تنظیمات را می‌پرسد.
 */
final class Prefs
{
    /** برچسب فارسی دسته‌ها */
    public const LABELS = [
        'homework' => 'تکالیف',
        'exams' => 'آزمون‌ها',
        'grades' => 'نمرات و کارنامه',
        'attendance' => 'حضور و غیاب',
        'requests' => 'درخواست‌ها و پاسخ آن‌ها',
        'camps' => 'اردوها و رضایت‌نامه',
        'announcements' => 'اطلاعیه‌ها و بخشنامه‌ها',
    ];

    /** نگاشت دسته‌های ماژول ارتباطات به دسته‌های تنظیمات */
    public const COMMS_MAP = [
        'attendance' => 'attendance',
        'grades' => 'grades',
        'homework' => 'homework',
        'exam' => 'exams',
        'schedule' => 'announcements',
        'fee' => 'announcements',
        'general' => 'announcements',
        'urgent' => null, // اعلان فوری همیشه ارسال می‌شود
        'other' => 'announcements',
    ];

    /** @return array<string, array{inapp: bool, sms: bool, email: bool}> */
    public static function forUser(User $user, ?int $studentId = null): array
    {
        $rows = NotificationPref::where('user_id', $user->id)
            ->where('student_id', $studentId)
            ->get()
            ->keyBy('category');

        $out = [];
        foreach (array_keys(self::LABELS) as $category) {
            $row = $rows->get($category);
            $out[$category] = [
                'inapp' => $row ? (bool) $row->inapp : true,
                'sms' => $row ? (bool) $row->sms : true,
                'email' => $row ? (bool) $row->email : false,
            ];
        }

        return $out;
    }

    /** @param array<string, array{inapp?: bool, sms?: bool, email?: bool}> $items */
    public static function save(User $user, array $items, ?int $studentId = null): void
    {
        DB::transaction(function () use ($user, $items, $studentId) {
            foreach ($items as $category => $channels) {
                if (! array_key_exists($category, self::LABELS) || ! is_array($channels)) {
                    continue;
                }

                NotificationPref::updateOrCreate(
                    ['user_id' => $user->id, 'student_id' => $studentId, 'category' => $category],
                    [
                        'inapp' => (bool) ($channels['inapp'] ?? true),
                        'sms' => (bool) ($channels['sms'] ?? true),
                        'email' => (bool) ($channels['email'] ?? false),
                    ],
                );
            }
        });
    }

    /** آیا کاربر اجازه دریافت این دسته از این کانال را دارد؟ (بدون تنظیم = پیش‌فرض) */
    public static function allows(?int $userId, ?string $category, string $channel): bool
    {
        if (! $userId || ! $category || ! in_array($channel, ['inapp', 'sms', 'email'], true)) {
            return true;
        }

        $pref = NotificationPref::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->whereNull('student_id')
            ->where('category', $category)
            ->first();

        if (! $pref) {
            return $channel !== 'email';
        }

        return (bool) $pref->{$channel};
    }

    public static function categoryFor(string $commsCategory): ?string
    {
        return self::COMMS_MAP[$commsCategory] ?? 'announcements';
    }
}
