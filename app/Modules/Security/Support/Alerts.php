<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** هشدار ورودهای مشکوک */
final class Alerts
{
    public static function loginCheck(User $user, int $sessionId, ?string $ip, array $dev, array $settings): void
    {
        $prev = DB::table('security_sessions')->where('user_id', $user->id)->where('id', '<>', $sessionId)->where('created_at', '>=', now()->subDays(90));
        if (! (clone $prev)->exists()) {
            return; // اولین ورود: مقایسه‌ای نیست
        }

        $knownIps = (clone $prev)->whereNotNull('ip')->distinct()->pluck('ip')->all();
        $knownDevices = (clone $prev)->whereNotNull('device_hash')->distinct()->pluck('device_hash')->all();
        $newIp = $ip && ! in_array($ip, $knownIps, true);
        $newDevice = ! in_array($dev['hash'], $knownDevices, true);

        $ids = array_values(array_filter([$user->username ? Lockout::norm((string) $user->username) : null, $user->mobile ? Lockout::norm((string) $user->mobile) : null]));
        $fails = $ids ? DB::table('security_login_logs')->whereIn('identifier', $ids)->where('status', 'failed')->where('created_at', '>=', now()->subMinutes(30))->count() : 0;

        $reasons = [];
        if ($newIp && $newDevice) {
            $reasons[] = 'دستگاه و نشانی IP تازه';
        }
        if ($fails >= 3) {
            $reasons[] = 'ورود موفق پس از چند تلاش ناموفق';
        }
        if (! $reasons) {
            return;
        }

        SecLog::event('login.suspicious', 'warning', ['reasons' => $reasons, 'ip' => $ip, 'device' => $dev['label']], $user->id, $user->school_id, 'user', $user->id);

        if (empty($settings['alerts']['suspicious_login'])) {
            return;
        }
        $text = implode('، ', $reasons).' — '.$dev['label'].($ip ? ' ('.$ip.')' : '');
        Notify::users($user->school_id, [$user->id], 'ورود مشکوک به حساب شما', 'ورودی با مشخصات زیر ثبت شد: '.$text.'. اگر خودتان نبوده‌اید، رمز عبور را تغییر دهید و نشست‌های فعال را ببندید.');
        if (! empty($settings['alerts']['notify_admins']) && $user->school_id) {
            Notify::admins((int) $user->school_id, 'ورود مشکوک: '.$user->name, 'برای کاربر «'.$user->name.'» ورود مشکوک ثبت شد: '.$text);
        }
    }
}
