<?php

namespace App\Modules\Security\Http\Middleware;

use App\Modules\Security\Support\Lockout;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Settings;
use Closure;
use Illuminate\Http\Request;

/** روی مسیر ورود (POST auth/login) نصب می‌شود: قفل حساب، ثبت ورودهای ناموفق */
class LoginGuard
{
    public function handle(Request $request, Closure $next)
    {
        $identifier = (string) ($request->input('login') ?? $request->input('username') ?? $request->input('mobile') ?? '');
        $ip = $request->ip();

        if ($identifier !== '' || $ip) {
            $until = Lockout::until($identifier, $ip);
            if ($until) {
                SecLog::login('locked', $identifier ?: null, null, null, 'locked');
                $minutes = max(1, (int) ceil(now()->diffInSeconds($until, false) / 60));

                return response()->json([
                    'message' => 'به‌دلیل تلاش‌های ناموفق پیاپی، ورود موقتاً مسدود شده است. حدود '.$minutes.' دقیقهٔ دیگر دوباره تلاش کنید.',
                    'code' => 'login_locked',
                ], 429)->header('Retry-After', (string) ($minutes * 60));
            }
        }

        $response = $next($request);
        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            if (! $request->attributes->get('security.logged')) {
                SecLog::login('success', $identifier ?: null, null, null, 'no_token_hook');
            }

            return $response;
        }

        // رمز نادرست معمولاً 401 یا 422 است؛ فقط وقتی هر دو فیلد فرستاده شده باشد ناموفق حساب می‌کنیم
        if (in_array($status, [401, 403, 422], true) && $identifier !== '' && $request->filled('password')) {
            SecLog::login('failed', $identifier, null, null, 'http_'.$status);

            $cfg = Settings::global()['lockout'];
            if (Lockout::until($identifier, null)) {
                SecLog::event('account.locked', 'warning', ['identifier' => Lockout::norm($identifier), 'max_attempts' => (int) $cfg['max_attempts']], null, null);
            }
        }

        return $response;
    }
}
