<?php

namespace App\Modules\Comms\Support;

use App\Modules\Comms\Models\Setting;
use Carbon\Carbon;

/** تنظیمات ارتباطات مدرسه و محاسبه ساعات مجاز ارسال */
final class Settings
{
    public static function for(int $schoolId): Setting
    {
        $s = Setting::withoutGlobalScopes()->where('school_id', $schoolId)->first();
        if (! $s) {
            $s = new Setting();
            $s->school_id = $schoolId;
            $s->save();
            $s = Setting::withoutGlobalScopes()->where('school_id', $schoolId)->first();
        }

        return $s;
    }

    /** نزدیک‌ترین زمان مجاز ارسال پیامک/ایمیل (اعلان فوری در صورت فعال‌بودن معافیت، بلافاصله) */
    public static function nextAllowed(Setting $s, Carbon $at, bool $urgent): Carbon
    {
        if ($urgent && $s->urgent_bypass) {
            return $at;
        }
        $m = $at->hour * 60 + $at->minute;
        $start = self::minutes($s->quiet_start);
        $end = self::minutes($s->quiet_end);
        if ($start === $end) {
            return $at;
        }

        $quiet = $start < $end ? ($m >= $start && $m < $end) : ($m >= $start || $m < $end);
        if (! $quiet) {
            return $at;
        }

        $target = $at->copy()->setTime(intdiv($end, 60), $end % 60, 0);
        if ($target->lte($at)) {
            $target->addDay();
        }

        return $target;
    }

    private static function minutes(string $hhmm): int
    {
        return (int) substr($hhmm, 0, 2) * 60 + (int) substr($hhmm, 3, 2);
    }
}
