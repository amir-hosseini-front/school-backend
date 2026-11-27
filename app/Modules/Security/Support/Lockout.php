<?php

namespace App\Modules\Security\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** قفل موقت حساب و نشانی IP پس از تلاش‌های ناموفق پیاپی */
final class Lockout
{
    public static function norm(string $v): string
    {
        return mb_strtolower(trim(strtr($v, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])));
    }

    /** زمان پایان قفل، یا null اگر قفل نیست */
    public static function until(string $identifier, ?string $ip): ?Carbon
    {
        $cfg = Settings::global()['lockout'];
        $window = now()->subMinutes(max(1, (int) $cfg['window_minutes']));
        $lock = max(1, (int) $cfg['lock_minutes']);
        $id = self::norm($identifier);

        if ($id !== '') {
            $barrier = DB::table('security_login_logs')->where('identifier', $id)->whereIn('status', ['success', 'unlock'])->max('created_at');
            $from = $barrier && Carbon::parse($barrier)->gt($window) ? Carbon::parse($barrier) : $window;
            $q = DB::table('security_login_logs')->where('identifier', $id)->where('status', 'failed')->where('created_at', '>', $from);
            if ((int) $q->count() >= (int) $cfg['max_attempts']) {
                $until = Carbon::parse($q->max('created_at'))->addMinutes($lock);
                if ($until->isFuture()) {
                    return $until;
                }
            }
        }

        if ($ip && (int) $cfg['ip_max_attempts'] > 0) {
            $q = DB::table('security_login_logs')->where('ip', $ip)->where('status', 'failed')->where('created_at', '>', $window);
            if ((int) $q->count() >= (int) $cfg['ip_max_attempts']) {
                $until = Carbon::parse($q->max('created_at'))->addMinutes($lock);
                if ($until->isFuture()) {
                    return $until;
                }
            }
        }

        return null;
    }

    /** آیا حساب (با نام کاربری یا موبایل) الان قفل است؟ */
    public static function isLocked(?string ...$identifiers): bool
    {
        foreach ($identifiers as $i) {
            if ($i && self::until($i, null)) {
                return true;
            }
        }

        return false;
    }

    /** باز کردن قفل: یک سابقهٔ «unlock» شمارش خطاهای قبلی را صفر می‌کند */
    public static function unlock(?string ...$identifiers): void
    {
        foreach (array_unique(array_filter(array_map(fn ($i) => $i ? self::norm($i) : null, $identifiers))) as $id) {
            DB::table('security_login_logs')->insert(['identifier' => $id, 'status' => 'unlock', 'reason' => 'by_admin', 'created_at' => now()]);
        }
    }
}
