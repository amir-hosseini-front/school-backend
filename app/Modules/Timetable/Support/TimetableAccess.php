<?php

namespace App\Modules\Timetable\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

final class TimetableAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('timetable.manage');
    }

    public static function staffId(): ?int
    {
        $user = Auth::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function student(): ?Student
    {
        $user = Auth::user();

        return $user ? Student::where('user_id', $user->id)->first() : null;
    }

    public static function requireStudent(): Student
    {
        $student = self::student();
        abort_unless($student, 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        return $student;
    }

    /** شاخص روز هفته: شنبه = 0 ... جمعه = 6 */
    public static function weekday(Carbon $date): int
    {
        return ($date->dayOfWeek + 1) % 7;
    }

    public const DAY_NAMES = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

    /** بازه تاریخ ورودی؛ حداکثر ۶۲ روز برای جلوگیری از پرس‌وجوی سنگین */
    public static function range(?string $from, ?string $to, int $defaultDays = 7): array
    {
        $start = $from ? Carbon::parse($from)->startOfDay() : now()->startOfDay();
        $end = $to ? Carbon::parse($to)->startOfDay() : $start->copy()->addDays($defaultDays - 1);
        abort_if($end->lt($start), 422, 'تاریخ پایان باید بعد از تاریخ شروع باشد.');
        abort_if($start->diffInDays($end) > 62, 422, 'بازه انتخابی حداکثر ۶۲ روز می‌تواند باشد.');

        return [$start, $end];
    }
}
