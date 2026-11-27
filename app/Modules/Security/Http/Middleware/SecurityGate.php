<?php

namespace App\Modules\Security\Http\Middleware;

use App\Models\User;
use App\Modules\Security\Models\UserSecurity;
use App\Modules\Security\Support\Notify;
use App\Modules\Security\Support\ScopeEnforcer;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Settings;
use App\Modules\Security\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * دروازهٔ امنیتی روی همهٔ مسیرهای API (به‌صورت خودکار نصب می‌شود):
 *  - پایان نشست بی‌فعالیت
 *  - اجبار احراز هویت دومرحله‌ای / تغییر رمز
 *  - کنترل ورود مدیر کل به مدرسه‌ها
 *  - ثبت و محدودیت دانلود و خروجی
 *  - ثبت/کنترل دسترسی به پرونده‌های محرمانه
 *  - هدرهای امنیتی
 */
class SecurityGate
{
    /** همیشه باز (برای نشست «ناقص» هم): وضعیت خود کاربر و خروج */
    private const OPEN = ['*/auth/*', '*/security/me', '*/security/health'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User) {
            if ($early = $this->check($request, $user)) {
                return $this->headers($early);
            }
        }

        return $this->headers($next($request));
    }

    private function check(Request $request, User $user): ?Response
    {
        $token = method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        $settings = Settings::for($user->school_id);
        $session = $token && isset($token->id) ? SessionTracker::current($token, $user) : null;

        // 1) نشست بی‌فعالیت
        $idle = (int) $settings['session']['idle_timeout_minutes'];
        if ($session && $idle > 0 && $session->last_seen_at && \Illuminate\Support\Carbon::parse($session->last_seen_at)->lt(now()->subMinutes($idle))) {
            SessionTracker::revokeTokens([(int) $token->id], 'idle');

            return $this->deny('نشست شما به‌دلیل عدم فعالیت پایان یافت. دوباره وارد شوید.', 'session_idle', 401);
        }
        if ($session) {
            SessionTracker::touch($session);
        }

        // 2) مدیر کل سامانه وارد مدرسه‌ای می‌شود؟
        if ($denied = $this->systemAccess($request, $user)) {
            return $denied;
        }

        // 3) وضعیت اجباری: دومرحله‌ای، تغییر رمز (هرکدام فقط مسیر لازم برای رفع خودش را باز می‌گذارد)
        if (! $request->is(...self::OPEN)) {
            $sec = UserSecurity::find($user->id);
            if ($sec && $sec->twoFactorEnabled() && $session && $session->two_factor_state === 'pending') {
                if (! $request->is('*/security/2fa/verify')) {
                    return $this->deny('تأیید دومرحله‌ای لازم است.', 'two_factor_required', 423);
                }
            } else {
                $maxAge = (int) $settings['password']['max_age_days'];
                $mustChange = $sec && $sec->must_change_password;
                $expired = $maxAge > 0 && $sec && $sec->password_changed_at && $sec->password_changed_at->lt(now()->subDays($maxAge));
                if (($mustChange || $expired) && ! $request->is('*/security/password')) {
                    return $this->deny($mustChange ? 'باید رمز عبور خود را تغییر دهید.' : 'رمز عبور شما منقضی شده است؛ لطفاً آن را تغییر دهید.', 'password_change_required', 423);
                }
                $required = (array) ($settings['two_factor']['required_roles'] ?? []);
                if ($required && (! $sec || ! $sec->twoFactorEnabled()) && $user->hasAnyRole($required) && ! $request->is('*/security/2fa', '*/security/2fa/*')) {
                    return $this->deny('برای نقش شما فعال‌سازی احراز هویت دومرحله‌ای اجباری است.', 'two_factor_setup_required', 423);
                }
            }
        }

        // 3.5) محدودیت کلاس/درس/پایه
        if ($user->school_id && ! $request->is('*/security/*', '*/auth/*')) {
            ScopeEnforcer::apply($user);
            if (ScopeEnforcer::violation($request, $user)) {
                SecLog::event('scope.denied', 'warning', ['path' => $request->path()], $user->id, $user->school_id);

                return $this->deny('این کلاس/درس/پایه در محدودهٔ دسترسی شما نیست.', 'scope_denied', 403);
            }
        }

        // 4) دانلود و خروجی
        if ($denied = $this->downloads($request, $user, $settings)) {
            return $denied;
        }

        // 5) پرونده‌های محرمانه
        return $this->confidential($request, $user, $settings);
    }

    private function systemAccess(Request $request, User $user): ?Response
    {
        if (! Tenant::isSystem($user) || $request->is('*/security/*', '*/auth/*')) {
            return null;
        }
        $sid = (int) $request->header('X-School-Id');
        if (! $sid) {
            return null;
        }

        $mode = Settings::for($sid)['system_access']['mode'] ?? 'allowed';
        if ($mode === 'grant_required') {
            $granted = DB::table('security_support_grants')->where('school_id', $sid)->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            if (! $granted) {
                SecLog::event('system.access_denied', 'warning', ['path' => $request->path()], $user->id, $sid);

                return $this->deny('مدیر این مدرسه دسترسی مدیران سامانه را فقط با مجوز موقت مجاز کرده است.', 'support_grant_required', 403);
            }
        }

        // ورود مدیر کل به مدرسه: حداکثر ساعتی یک‌بار ثبت و به مدیر مدرسه اعلان می‌شود
        if (Cache::add('sec.sysaccess.'.$user->id.'.'.$sid, 1, 3600)) {
            SecLog::event('system.access', 'warning', ['path' => $request->path()], $user->id, $sid);
            Notify::admins($sid, 'دسترسی مدیر سامانه به اطلاعات مدرسه', 'مدیر سامانه «'.$user->name.'» به داده‌های مدرسهٔ شما دسترسی یافت.');
        }

        return null;
    }

    private function downloads(Request $request, User $user, array $settings): ?Response
    {
        $cfg = $settings['downloads'];
        if (! $request->isMethod('GET') || ! $request->is(...(array) config('security.download_patterns'))) {
            return null;
        }

        if (! empty($cfg['restrict'])) {
            $hKey = 'sec.dl.h.'.$user->id.'.'.now()->format('YmdH');
            $dKey = 'sec.dl.d.'.$user->id.'.'.now()->format('Ymd');
            Cache::add($hKey, 0, 3700);
            Cache::add($dKey, 0, 90000);
            $h = (int) Cache::increment($hKey);
            $d = (int) Cache::increment($dKey);
            if (($cfg['max_per_hour'] > 0 && $h > (int) $cfg['max_per_hour']) || ($cfg['max_per_day'] > 0 && $d > (int) $cfg['max_per_day'])) {
                SecLog::event('download.blocked', 'warning', ['path' => $request->path(), 'hour' => $h, 'day' => $d], $user->id, $user->school_id);

                return $this->deny('سقف دانلود و خروجی‌گیری شما پر شده است؛ بعداً دوباره تلاش کنید.', 'download_limit', 429);
            }
        }
        if (! empty($cfg['log'])) {
            SecLog::event('download', 'info', ['path' => $request->path()], $user->id, $user->school_id);
        }

        return null;
    }

    private function confidential(Request $request, User $user, array $settings): ?Response
    {
        if (! $request->isMethod('GET')) {
            return null;
        }
        $type = null;
        foreach ((array) config('security.confidential_routes') as $t => $patterns) {
            if ($request->is(...(array) $patterns)) {
                $type = $t;
                break;
            }
        }
        if (! $type) {
            return null;
        }

        $params = $request->route() ? array_values($request->route()->parameters()) : [];
        $rid = isset($params[0]) && is_numeric($params[0]) ? (int) $params[0] : null;
        $cfg = $settings['confidential'];
        $sid = $user->school_id ?: (Tenant::id() ?: null);

        if (! empty($cfg['enforce']) && ! $user->hasAnyRole((array) config('security.confidential_bypass_roles'))) {
            $ok = $sid && DB::table('security_confidential_grants')->where('school_id', $sid)->where('user_id', $user->id)->where('resource_type', $type)
                ->where(fn ($q) => $q->whereNull('resource_id')->when($rid, fn ($qq) => $qq->orWhere('resource_id', $rid)))
                ->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            if (! $ok) {
                SecLog::event('confidential.denied', 'warning', ['type' => $type, 'path' => $request->path()], $user->id, $sid, $type, $rid);

                return $this->deny('برای دسترسی به این پرونده محرمانه مجوز موقت لازم است؛ آن را از مدیر درخواست کنید.', 'confidential_grant_required', 403);
            }
        }
        if (! empty($cfg['log_views'])) {
            SecLog::event('confidential.view', 'info', ['type' => $type], $user->id, $sid, $type, $rid);
        }

        return null;
    }

    private function deny(string $message, string $code, int $status): Response
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }

    private function headers(Response $response): Response
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        if (request()->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
