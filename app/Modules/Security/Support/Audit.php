<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use App\Modules\Security\Models\SecurityBackup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** چک‌لیست سلامت امنیتی سامانه */
final class Audit
{
    private static function c(string $key, string $title, string $status, string $detail): array
    {
        return compact('key', 'title', 'status', 'detail');
    }

    /** حساب‌های مدیریتی/نمونه که هنوز رمز پیش‌فرض دارند (۱۵ دقیقه کش می‌شود، چون bcrypt کند است) */
    private static function defaultPasswordUsers(?int $sid): array
    {
        return Cache::remember('security.audit.defpw.'.($sid ?: 'all'), 900, function () use ($sid) {
            $q = User::query()->where(fn ($w) => $w->whereIn('mobile', ['09120000001', '09120000002'])->orWhereHas('roles', fn ($r) => $r->whereIn('name', ['admin', 'deputy'])));
            if ($sid) {
                $q->where('school_id', $sid);
            }
            $bad = [];
            foreach ($q->limit(15)->get(['id', 'name', 'password']) as $u) {
                if (Hash::check('password', (string) $u->password)) {
                    $bad[] = $u->name;
                }
            }

            return $bad;
        });
    }

    public static function checks(?int $sid): array
    {
        $s = Settings::for($sid);
        $out = [];

        $hooked = app()->bound('security.hooked');
        $out[] = self::c('hooks', 'لایهٔ امنیتی فعال است', $hooked ? 'ok' : 'fail', $hooked ? 'ثبت نشست، قفل ورود و دروازهٔ امنیتی روی درخواست‌ها اجرا می‌شود.' : 'شنوندهٔ app/Listeners/Security/BootSecurity اجرا نشده است. php artisan event:clear بزنید؛ اگر کشف خودکار رویدادها خاموش است، در AppServiceProvider::boot خط Event::listen(\Illuminate\Routing\Events\RouteMatched::class, \App\Listeners\Security\BootSecurity::class); را اضافه کنید.');

        $out[] = self::c('debug', 'حالت اشکال‌زدایی خاموش است', config('app.debug') ? 'fail' : 'ok', config('app.debug') ? 'APP_DEBUG=true است و جزئیات خطا برای کاربران نمایش داده می‌شود؛ در محیط واقعی false کنید.' : 'APP_DEBUG خاموش است.');
        $out[] = self::c('env', 'محیط اجرا production است', app()->environment('production') ? 'ok' : 'warn', 'APP_ENV='.app()->environment());
        $out[] = self::c('https', 'ارتباط رمزنگاری‌شده (HTTPS)', request()->isSecure() ? 'ok' : 'warn', request()->isSecure() ? 'درخواست جاری از HTTPS آمده است.' : 'درخواست جاری HTTPS نیست. در محیط واقعی حتماً TLS فعال باشد (اگر پشت پراکسی هستید، TrustProxies را تنظیم کنید).');

        $bad = self::defaultPasswordUsers($sid);
        $out[] = self::c('defpw', 'رمز پیش‌فرض (password) تغییر کرده است', $bad ? 'fail' : 'ok', $bad ? 'این حساب‌ها هنوز رمز پیش‌فرض دارند: '.implode('، ', $bad) : 'حساب مدیریتی با رمز پیش‌فرض پیدا نشد.');

        $adminQ = User::query()->whereHas('roles', fn ($r) => $r->whereIn('name', ['admin', 'deputy']));
        if ($sid) {
            $adminQ->where('school_id', $sid);
        }
        $adminIds = $adminQ->pluck('id');
        $with2fa = $adminIds->isEmpty() ? 0 : DB::table('security_user_settings')->whereIn('user_id', $adminIds->all())->whereNotNull('two_factor_confirmed_at')->count();
        $out[] = self::c('admin2fa', 'مدیران و معاونان دومرحله‌ای دارند', $adminIds->count() === $with2fa ? 'ok' : 'warn', $with2fa.' از '.$adminIds->count().' حساب مدیریتی احراز هویت دومرحله‌ای دارد.');

        $min = (int) $s['password']['min_length'];
        $out[] = self::c('pwlen', 'حداقل طول رمز عبور', $min >= 8 ? 'ok' : 'warn', 'حداقل طول: '.$min);
        $idle = (int) $s['session']['idle_timeout_minutes'];
        $out[] = self::c('idle', 'پایان خودکار نشست بی‌فعالیت', $idle > 0 ? 'ok' : 'warn', $idle > 0 ? $idle.' دقیقه' : 'غیرفعال است.');

        $hb = (int) Cache::get('security.heartbeat', 0);
        $alive = $hb && now()->timestamp - $hb < 300;
        $out[] = self::c('cron', 'زمان‌بند (cron) در حال اجراست', $alive ? 'ok' : 'warn', $alive ? 'آخرین ضربان زمان‌بند کمتر از ۵ دقیقه پیش بوده است.' : 'ضربان زمان‌بند دیده نشد؛ پشتیبان‌گیری خودکار و پاک‌سازی بدون cron اجرا نمی‌شود: * * * * * php artisan schedule:run');

        $ext = extension_loaded('openssl') && extension_loaded('zlib');
        $out[] = self::c('ext', 'افزونه‌های openssl و zlib (برای پشتیبان رمزشده)', $ext ? 'ok' : 'fail', $ext ? 'نصب هستند.' : 'یکی از افزونه‌ها نصب نیست.');

        if (BackupAccess::allowed(request()->user())) {
            $last = SecurityBackup::query()->where('status', 'ok')->latest('id')->first();
            $age = $last ? $last->created_at->diffInHours(now()) : null;
            $out[] = self::c('backup', 'پشتیبان اخیر موجود است', ! $last ? 'fail' : ($age > 48 ? 'warn' : 'ok'), ! $last ? 'هنوز پشتیبانی گرفته نشده است.' : 'آخرین پشتیبان '.$age.' ساعت پیش.');
        }

        return $out;
    }

    public static function stats(?int $sid): array
    {
        $logs = fn () => Tenant::scope(DB::table('security_login_logs'));
        $cfg = Settings::global()['lockout'];
        $window = now()->subMinutes((int) $cfg['window_minutes']);

        $cand = $logs()->where('status', 'failed')->where('created_at', '>', $window)->whereNotNull('identifier')->groupBy('identifier')
            ->havingRaw('COUNT(*) >= ?', [(int) $cfg['max_attempts']])->limit(50)->pluck('identifier')->all();
        $locked = count(array_filter($cand, fn ($i) => Lockout::until($i, null)));

        $users = Tenant::scope(DB::table('users'));
        $total = (clone $users)->where('is_active', true)->count();
        $with2fa = DB::table('security_user_settings as s')->join('users as u', 'u.id', '=', 's.user_id')->whereNotNull('s.two_factor_confirmed_at')
            ->when($sid, fn ($q) => $q->where('u.school_id', $sid))->count();

        $days = [];
        $rows = $logs()->where('created_at', '>=', now()->subDays(6)->startOfDay())->whereIn('status', ['success', 'failed'])
            ->selectRaw('DATE(created_at) as d, status, COUNT(*) as c')->groupBy('d', 'status')->get();
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $days[] = ['date' => $d, 'success' => (int) ($rows->first(fn ($r) => $r->d === $d && $r->status === 'success')->c ?? 0), 'failed' => (int) ($rows->first(fn ($r) => $r->d === $d && $r->status === 'failed')->c ?? 0)];
        }

        $events = Tenant::scope(DB::table('security_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id'), 'e.school_id');

        return [
            'active_sessions' => Tenant::scope(DB::table('security_sessions as s')->join('personal_access_tokens as t', 't.id', '=', 's.token_id')->whereNull('s.ended_at'), 's.school_id')->count(),
            'failed_24h' => $logs()->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'locked_now' => $locked,
            'users_total' => $total,
            'users_2fa' => $with2fa,
            'suspicious_7d' => Tenant::scope(DB::table('security_events'))->where('event', 'login.suspicious')->where('created_at', '>=', now()->subDays(7))->count(),
            'logins_by_day' => $days,
            'recent_events' => (clone $events)->whereIn('e.severity', ['warning', 'critical'])->orderByDesc('e.id')->limit(8)->get(['e.id', 'e.event', 'e.severity', 'e.created_at', 'u.name as user_name']),
        ];
    }
}
