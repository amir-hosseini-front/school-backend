<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Models\UserSecurity;
use App\Modules\Security\Support\ConsentService;
use App\Modules\Security\Support\Lockout;
use App\Modules\Security\Support\PasswordPolicy;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Settings;
use App\Modules\Security\Support\Totp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** امنیت حساب خود کاربر: وضعیت، رمز، نشست‌ها، دومرحله‌ای، حریم خصوصی */
class SelfController extends Controller
{
    private function tokenId(Request $request): ?int
    {
        $t = $request->user()->currentAccessToken();

        return $t && isset($t->id) ? (int) $t->id : null;
    }

    private function throttle(string $key, int $max = 5): void
    {
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429, 'تلاش‌های ناموفق بیش از حد؛ چند دقیقه بعد دوباره تلاش کنید.');
    }

    public function health(): JsonResponse
    {
        return response()->json(['hooks' => app()->bound('security.hooked'), 'time' => now()->toIso8601String()]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settings = Settings::for($user->school_id);
        $sec = UserSecurity::find($user->id);
        $tid = $this->tokenId($request);
        $session = $tid ? SessionTracker::current($request->user()->currentAccessToken(), $user) : null;

        $enabled = (bool) ($sec && $sec->twoFactorEnabled());
        $required = (array) ($settings['two_factor']['required_roles'] ?? []);
        $maxAge = (int) $settings['password']['max_age_days'];
        $expired = $maxAge > 0 && $sec && $sec->password_changed_at && $sec->password_changed_at->lt(now()->subDays($maxAge));

        return response()->json([
            'two_factor_enabled' => $enabled,
            'two_factor_pending' => $enabled && $session && $session->two_factor_state === 'pending',
            'two_factor_setup_required' => ! $enabled && $required && $user->hasAnyRole($required),
            'password_change_required' => (bool) (($sec && $sec->must_change_password) || $expired),
            'password_policy' => $settings['password'],
            'pending_consents' => ConsentService::pendingRequired($user),
            'is_system_admin' => empty($user->school_id),
        ]);
    }

    // ---------- رمز عبور ----------

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', 'confirmed', 'max:200']]);

        $key = 'sec-pw:'.$user->id;
        $this->throttle($key);
        if (! Hash::check($data['current_password'], $user->password)) {
            RateLimiter::hit($key, 900);
            abort(422, 'رمز فعلی نادرست است.');
        }
        abort_if(Hash::check($data['password'], $user->password), 422, 'رمز جدید باید با رمز فعلی متفاوت باشد.');
        PasswordPolicy::validate($data['password'], Settings::for($user->school_id)['password'], [$user->username, $user->mobile]);

        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($data['password']), 'updated_at' => now()]);
        $sec = UserSecurity::forUser($user->id);
        $sec->must_change_password = false;
        $sec->password_changed_at = now();
        $sec->save();

        $closed = SessionTracker::revokeUser($user->id, $this->tokenId($request), 'password');
        SecLog::event('password.changed', 'info', ['sessions_closed' => $closed], $user->id, $user->school_id, 'user', $user->id);
        RateLimiter::clear($key);

        return response()->json(['message' => 'رمز عبور تغییر کرد. نشست‌های دیگر بسته شد.']);
    }

    // ---------- نشست‌ها ----------

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $this->tokenId($request);

        $rows = DB::table('security_sessions as s')->join('personal_access_tokens as t', 't.id', '=', 's.token_id')
            ->where('s.user_id', $user->id)->whereNull('s.ended_at')->orderByDesc('s.last_seen_at')
            ->get(['s.id', 's.token_id', 's.device', 's.browser', 's.platform', 's.ip', 's.created_at', 's.last_seen_at', 's.two_factor_state', 't.last_used_at']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => (int) $r->id, 'device' => $r->device, 'browser' => $r->browser, 'platform' => $r->platform, 'ip' => $r->ip,
            'created_at' => $r->created_at, 'last_seen_at' => max((string) $r->last_seen_at, (string) $r->last_used_at) ?: null,
            'two_factor_state' => $r->two_factor_state, 'current' => (int) $r->token_id === $current,
        ])->values()]);
    }

    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $row = DB::table('security_sessions')->where('id', $id)->where('user_id', $request->user()->id)->whereNull('ended_at')->first();
        abort_unless($row, 404, 'نشست پیدا نشد.');

        SessionTracker::revokeTokens([(int) $row->token_id], 'revoked');
        SecLog::event('session.revoked', 'info', ['session' => $id], $request->user()->id, $request->user()->school_id, 'session', $id);

        return response()->json(null, 204);
    }

    public function revokeOthers(Request $request): JsonResponse
    {
        $n = SessionTracker::revokeUser($request->user()->id, $this->tokenId($request), 'revoked');
        SecLog::event('session.revoked_others', 'info', ['count' => $n], $request->user()->id, $request->user()->school_id);

        return response()->json(['closed' => $n]);
    }

    public function loginHistory(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = array_values(array_filter([$user->username ? Lockout::norm((string) $user->username) : null, $user->mobile ? Lockout::norm((string) $user->mobile) : null]));

        $rows = DB::table('security_login_logs')->where(fn ($q) => $q->where('user_id', $user->id)->orWhereIn('identifier', $ids ?: ['-']))
            ->orderByDesc('id')->limit(30)->get(['status', 'reason', 'ip', 'device', 'created_at']);

        return response()->json(['data' => $rows]);
    }

    // ---------- احراز هویت دومرحله‌ای ----------

    public function twoFactor(Request $request): JsonResponse
    {
        $sec = UserSecurity::find($request->user()->id);

        return response()->json([
            'enabled' => (bool) ($sec && $sec->twoFactorEnabled()),
            'confirmed_at' => $sec?->two_factor_confirmed_at,
            'recovery_left' => $sec && $sec->twoFactorEnabled() ? count((array) $sec->two_factor_recovery) : 0,
        ]);
    }

    public function twoFactorSetup(Request $request): JsonResponse
    {
        $user = $request->user();
        $sec = UserSecurity::forUser($user->id);
        abort_if($sec->twoFactorEnabled(), 422, 'احراز هویت دومرحله‌ای از قبل فعال است.');

        $sec->two_factor_secret = Totp::secret();
        $sec->two_factor_confirmed_at = null;
        $sec->save();

        $issuer = (string) config('app.name', 'School');

        return response()->json([
            'secret' => $sec->two_factor_secret,
            'uri' => Totp::uri($sec->two_factor_secret, (string) ($user->username ?: $user->mobile ?: $user->id), $issuer),
            'issuer' => $issuer,
        ]);
    }

    public function twoFactorEnable(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $sec = UserSecurity::forUser($user->id);
        abort_if($sec->twoFactorEnabled() || empty($sec->two_factor_secret), 422, 'ابتدا راه‌اندازی را شروع کنید.');

        $key = 'sec-2fa-en:'.$user->id;
        $this->throttle($key);
        $step = Totp::match($sec->two_factor_secret, (string) $request->input('code'));
        if ($step === null) {
            RateLimiter::hit($key, 600);
            abort(422, 'کد نادرست است. ساعت گوشی را بررسی کنید و دوباره تلاش کنید.');
        }
        RateLimiter::clear($key);

        $codes = Totp::recoveryCodes();
        $sec->two_factor_confirmed_at = now();
        $sec->two_factor_last_step = $step;
        $sec->two_factor_recovery = $codes['hashed'];
        $sec->save();

        $tid = $this->tokenId($request);
        DB::table('security_sessions')->where('user_id', $user->id)->whereNull('ended_at')->update(['two_factor_state' => 'pending']);
        if ($tid) {
            DB::table('security_sessions')->where('token_id', $tid)->update(['two_factor_state' => 'verified']);
        }
        SecLog::event('2fa.enabled', 'info', [], $user->id, $user->school_id, 'user', $user->id);

        return response()->json(['recovery_codes' => $codes['plain']]);
    }

    public function twoFactorVerify(Request $request): JsonResponse
    {
        $user = $request->user();
        $sec = UserSecurity::find($user->id);
        abort_unless($sec && $sec->twoFactorEnabled(), 422, 'احراز هویت دومرحله‌ای فعال نیست.');

        $key = 'sec-2fa:'.$user->id;
        $this->throttle($key);

        $ok = false;
        $code = trim((string) $request->input('code', ''));
        $recovery = trim((string) $request->input('recovery_code', ''));
        if ($code !== '') {
            $step = Totp::match($sec->two_factor_secret, $code);
            if ($step !== null && $step > (int) $sec->two_factor_last_step) {
                $sec->two_factor_last_step = $step;
                $ok = true;
            }
        } elseif ($recovery !== '') {
            $list = (array) $sec->two_factor_recovery;
            $i = array_search(Totp::hashRecovery($recovery), $list, true);
            if ($i !== false) {
                unset($list[$i]);
                $sec->two_factor_recovery = array_values($list);
                $ok = true;
                SecLog::event('2fa.recovery_used', 'warning', ['left' => count($list)], $user->id, $user->school_id);
            }
        }

        if (! $ok) {
            RateLimiter::hit($key, 600);
            SecLog::login('2fa_failed', $user->username ?: $user->mobile, $user->id, $user->school_id);
            if (RateLimiter::tooManyAttempts($key, 5) && $this->tokenId($request)) {
                SessionTracker::revokeTokens([$this->tokenId($request)], 'revoked');
                abort(429, 'تلاش‌های ناموفق بیش از حد؛ از سامانه خارج شدید.');
            }
            abort(422, 'کد نادرست است.');
        }

        RateLimiter::clear($key);
        $sec->save();
        if ($tid = $this->tokenId($request)) {
            DB::table('security_sessions')->where('token_id', $tid)->update(['two_factor_state' => 'verified']);
        }
        SecLog::login('2fa_ok', $user->username ?: $user->mobile, $user->id, $user->school_id);

        return response()->json(['message' => 'تأیید شد.']);
    }

    public function twoFactorDisable(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:12']]);
        $sec = UserSecurity::find($user->id);
        abort_unless($sec && $sec->twoFactorEnabled(), 422, 'احراز هویت دومرحله‌ای فعال نیست.');
        $required = (array) (Settings::for($user->school_id)['two_factor']['required_roles'] ?? []);
        abort_if($required && $user->hasAnyRole($required), 422, 'برای نقش شما احراز هویت دومرحله‌ای اجباری است و غیرفعال نمی‌شود.');

        $key = 'sec-2fa-off:'.$user->id;
        $this->throttle($key);
        if (! Hash::check((string) $request->input('password'), $user->password) || Totp::match($sec->two_factor_secret, (string) $request->input('code')) === null) {
            RateLimiter::hit($key, 900);
            abort(422, 'رمز عبور یا کد نادرست است.');
        }
        RateLimiter::clear($key);

        $sec->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        DB::table('security_sessions')->where('user_id', $user->id)->whereNull('ended_at')->update(['two_factor_state' => 'n/a']);
        SecLog::event('2fa.disabled', 'warning', [], $user->id, $user->school_id, 'user', $user->id);

        return response()->json(['message' => 'احراز هویت دومرحله‌ای غیرفعال شد.']);
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate(['password' => ['required', 'string']]);
        $sec = UserSecurity::find($user->id);
        abort_unless($sec && $sec->twoFactorEnabled(), 422, 'احراز هویت دومرحله‌ای فعال نیست.');

        $key = 'sec-2fa-rc:'.$user->id;
        $this->throttle($key);
        if (! Hash::check((string) $request->input('password'), $user->password)) {
            RateLimiter::hit($key, 900);
            abort(422, 'رمز عبور نادرست است.');
        }
        RateLimiter::clear($key);

        $codes = Totp::recoveryCodes();
        $sec->two_factor_recovery = $codes['hashed'];
        $sec->save();
        SecLog::event('2fa.recovery_regenerated', 'info', [], $user->id, $user->school_id);

        return response()->json(['recovery_codes' => $codes['plain']]);
    }

    // ---------- رضایت و حریم خصوصی ----------

    public function privacy(Request $request): JsonResponse
    {
        return response()->json(['data' => ConsentService::forUser($request->user())]);
    }

    public function acceptConsent(Request $request): JsonResponse
    {
        $user = $request->user();
        $id = (int) $request->validate(['consent_id' => ['required', 'integer']])['consent_id'];
        $c = ConsentService::forUser($user)->firstWhere('id', $id);
        abort_unless($c, 404, 'متن رضایت پیدا نشد.');

        if (! $c['accepted']) {
            DB::table('security_consent_acceptances')->insertOrIgnore([
                'school_id' => $user->school_id, 'consent_id' => $id, 'user_id' => $user->id, 'version' => $c['version'],
                'ip' => $request->ip(), 'accepted_at' => now(),
            ]);
            SecLog::event('consent.accepted', 'info', ['title' => $c['title'], 'version' => $c['version']], $user->id, $user->school_id, 'consent', $id);
        }

        return response()->json(['message' => 'ثبت شد.']);
    }
}
