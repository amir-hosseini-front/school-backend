<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Models\UserSecurity;
use App\Modules\Security\Support\Lockout;
use App\Modules\Security\Support\PasswordPolicy;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Settings;
use App\Modules\Security\Support\Totp;
use App\Support\Notifications\NotificationOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * فراموشی رمز (بدون ورود): کد شش‌رقمی از طریق صف پیامک (notification_outbox) ارسال می‌شود.
 * ارسال واقعی پیامک را همان ماژول پیام‌رسانی انجام می‌دهد که صف را خالی می‌کند.
 * پاسخ درخواست همیشه یکسان است تا وجود یا نبود حساب لو نرود.
 */
class RecoveryController extends Controller
{
    private function findUser(string $login): ?User
    {
        $login = Lockout::norm($login);
        if ($login === '') {
            return null;
        }

        return User::query()->where('mobile', $login)->orWhere('email', $login)->orWhere('username', $login)->first();
    }

    private function enabled(): array
    {
        $cfg = Settings::global()['recovery'];
        abort_unless(! empty($cfg['enabled']), 403, 'بازیابی رمز از طریق پیامک فعال نیست؛ با مدیر مدرسه تماس بگیرید.');

        return $cfg;
    }

    public function request(Request $request): JsonResponse
    {
        $cfg = $this->enabled();
        $login = (string) $request->validate(['login' => ['required', 'string', 'max:120']])['login'];
        $generic = response()->json(['message' => 'اگر حسابی با این مشخصات وجود داشته باشد، کد بازیابی به شمارهٔ موبایل ثبت‌شده پیامک می‌شود.']);

        $ipKey = 'sec-rec-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            return $generic;
        }
        RateLimiter::hit($ipKey, 3600);

        $user = $this->findUser($login);
        if (! $user || ! $user->is_active || ! $user->mobile || ! $user->school_id) {
            SecLog::event('recovery.requested_unknown', 'info', ['login' => Lockout::norm($login)], null, null);

            return $generic;
        }
        $userKey = 'sec-rec-user:'.$user->id;
        if (RateLimiter::tooManyAttempts($userKey, 3)) {
            return $generic;
        }
        RateLimiter::hit($userKey, 3600);

        $code = (string) random_int(100000, 999999);
        DB::table('security_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
        DB::table('security_recovery_codes')->insert([
            'user_id' => $user->id, 'code_hash' => Totp::hashRecovery($code), 'ip' => $request->ip(),
            'expires_at' => now()->addMinutes((int) $cfg['code_minutes']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        NotificationOutbox::withoutGlobalScopes()->create([
            'school_id' => $user->school_id, 'channel' => 'sms', 'recipient_type' => 'user', 'recipient_id' => $user->id,
            'recipient_name' => $user->name, 'recipient_mobile' => $user->mobile, 'subject' => 'بازیابی رمز',
            'body' => 'کد بازیابی رمز عبور: '.$code.' (تا '.(int) $cfg['code_minutes'].' دقیقه معتبر است). اگر شما درخواست نداده‌اید، این پیام را نادیده بگیرید.',
            'status' => 'pending', 'topic' => 'recovery', 'dedupe_key' => 'recovery:'.$user->id.':'.now()->timestamp,
        ]);
        SecLog::event('recovery.requested', 'info', [], $user->id, $user->school_id, 'user', $user->id);
        if (app()->environment('local')) {
            Log::info('کد بازیابی رمز (فقط محیط local): '.$user->mobile.' → '.$code);
        }

        return $generic;
    }

    public function reset(Request $request): JsonResponse
    {
        $this->enabled();
        $d = $request->validate([
            'login' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:12'],
            'password' => ['required', 'string', 'confirmed', 'max:200'], 'two_factor_code' => ['nullable', 'string', 'max:20'],
        ]);
        $bad = fn () => abort(422, 'کد نادرست یا منقضی شده است.');

        $key = 'sec-rec-try:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 15), 429, 'تلاش‌های ناموفق بیش از حد؛ بعداً دوباره تلاش کنید.');

        $user = $this->findUser($d['login']);
        if (! $user) {
            RateLimiter::hit($key, 900);
            $bad();
        }
        $row = DB::table('security_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->first();
        if (! $row || $row->attempts >= 5) {
            RateLimiter::hit($key, 900);
            $bad();
        }
        DB::table('security_recovery_codes')->where('id', $row->id)->increment('attempts');
        if (! hash_equals($row->code_hash, Totp::hashRecovery(Lockout::norm($d['code'])))) {
            RateLimiter::hit($key, 900);
            SecLog::event('recovery.failed', 'warning', [], $user->id, $user->school_id, 'user', $user->id);
            $bad();
        }

        // اگر دومرحله‌ای فعال است، فقط داشتن گوشی (پیامک) برای تصاحب حساب کافی نیست
        $sec = UserSecurity::forUser($user->id);
        if ($sec->twoFactorEnabled()) {
            $tf = (string) ($d['two_factor_code'] ?? '');
            $ok = $tf !== '' && Totp::match($sec->two_factor_secret, $tf) !== null;
            abort_unless($ok, 422, 'برای این حساب کد برنامهٔ احراز هویت دومرحله‌ای هم لازم است.');
        }

        PasswordPolicy::validate($d['password'], Settings::for($user->school_id)['password'], [$user->username, $user->mobile]);
        abort_if(Hash::check($d['password'], $user->password), 422, 'رمز جدید باید با رمز فعلی متفاوت باشد.');

        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($d['password']), 'updated_at' => now()]);
        DB::table('security_recovery_codes')->where('user_id', $user->id)->update(['used_at' => now()]);
        $sec->must_change_password = false;
        $sec->password_changed_at = now();
        $sec->save();
        Lockout::unlock($user->username, $user->mobile, $user->email);
        SessionTracker::revokeUser($user->id, null, 'password');
        SecLog::event('password.recovered', 'warning', [], $user->id, $user->school_id, 'user', $user->id);
        RateLimiter::clear($key);

        return response()->json(['message' => 'رمز عبور تغییر کرد. اکنون وارد شوید.']);
    }
}
