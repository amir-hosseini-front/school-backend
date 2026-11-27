<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use App\Modules\Security\Models\UserSecurity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** ردیابی نشست‌ها (توکن‌های Sanctum): دستگاه، IP، آخرین فعالیت، پایان نشست */
final class SessionTracker
{
    private static bool $hooked = false;

    /** هر ورود موفق = ساخته‌شدن یک توکن؛ هر خروج = حذف توکن. این دو را بدون دست‌زدن به کنترلر ورود می‌گیریم. */
    public static function registerHooks(): void
    {
        if (self::$hooked) {
            return;
        }
        self::$hooked = true;

        $model = Sanctum::$personalAccessTokenModel;
        $model::created(fn ($token) => self::started($token));
        $model::deleted(fn ($token) => self::ended($token));
    }

    private static function tokenModel(): string
    {
        return Sanctum::$personalAccessTokenModel;
    }

    public static function started($token): void
    {
        try {
            $user = $token->tokenable;
            if (! $user instanceof User) {
                return;
            }

            $req = request();
            $ip = $req->ip();
            $ua = Str::limit((string) $req->userAgent(), 250, '');
            $dev = Device::parse($ua);
            $settings = Settings::for($user->school_id);
            $sec = UserSecurity::forUser($user->id);

            $sessionId = DB::table('security_sessions')->insertGetId([
                'school_id' => $user->school_id, 'user_id' => $user->id, 'token_id' => $token->id,
                'ip' => $ip, 'user_agent' => $ua, 'device_hash' => $dev['hash'], 'device' => $dev['label'],
                'browser' => $dev['browser'], 'platform' => $dev['platform'],
                'two_factor_state' => $sec->twoFactorEnabled() ? 'pending' : 'n/a',
                'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            $req->attributes->set('security.logged', true);
            SecLog::login('success', $user->username ?: $user->mobile, $user->id, $user->school_id);

            self::applyTokenLifetime($token, (int) $settings['session']['token_lifetime_days']);
            Alerts::loginCheck($user, $sessionId, $ip, $dev, $settings);
            self::limitSessions($user, (int) $token->id, (int) $settings['session']['max_sessions']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function applyTokenLifetime($token, int $days): void
    {
        if ($days <= 0) {
            return;
        }
        try {
            $token->forceFill(['expires_at' => now()->addDays($days)])->saveQuietly();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** اگر تعداد نشست‌های هم‌زمان از سقف بیشتر شد، قدیمی‌ترین‌ها بسته می‌شوند */
    private static function limitSessions(User $user, int $keepTokenId, int $max): void
    {
        if ($max <= 0) {
            return;
        }
        $old = DB::table('security_sessions')->where('user_id', $user->id)->whereNull('ended_at')->whereNotNull('token_id')
            ->where('token_id', '<>', $keepTokenId)->orderByDesc('id')->skip(max(0, $max - 1))->take(200)->pluck('token_id')->all();
        if ($old) {
            self::revokeTokens($old, 'revoked');
        }
    }

    public static function ended($token): void
    {
        try {
            $reason = (string) request()->attributes->get('security.end_reason', 'logout');
            $n = DB::table('security_sessions')->where('token_id', $token->id)->whereNull('ended_at')
                ->update(['ended_at' => now(), 'end_reason' => $reason, 'updated_at' => now()]);
            if ($n && $reason === 'logout') {
                $u = User::query()->find($token->tokenable_id);
                SecLog::login('logout', $u?->username ?: $u?->mobile, (int) $token->tokenable_id, $u?->school_id);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** ردیف نشست برای توکن جاری؛ برای توکن‌های قدیمی (قبل از نصب ماژول) ساخته می‌شود */
    public static function current($token, User $user): ?object
    {
        $row = DB::table('security_sessions')->where('token_id', $token->id)->first();
        if ($row) {
            return $row;
        }

        $req = request();
        $ua = Str::limit((string) $req->userAgent(), 250, '');
        $dev = Device::parse($ua);
        $sec = UserSecurity::forUser($user->id);
        DB::table('security_sessions')->insertOrIgnore([
            'school_id' => $user->school_id, 'user_id' => $user->id, 'token_id' => $token->id,
            'ip' => $req->ip(), 'user_agent' => $ua, 'device_hash' => $dev['hash'], 'device' => $dev['label'],
            'browser' => $dev['browser'], 'platform' => $dev['platform'],
            'two_factor_state' => $sec->twoFactorEnabled() ? 'pending' : 'n/a',
            'last_seen_at' => now(), 'created_at' => $token->created_at ?? now(), 'updated_at' => now(),
        ]);

        return DB::table('security_sessions')->where('token_id', $token->id)->first();
    }

    public static function touch(object $session): void
    {
        $last = $session->last_seen_at ? \Illuminate\Support\Carbon::parse($session->last_seen_at) : null;
        if (! $last || $last->lt(now()->subSeconds(60))) {
            DB::table('security_sessions')->where('id', $session->id)->update(['last_seen_at' => now()]);
        }
    }

    /** @param int[] $tokenIds */
    public static function revokeTokens(array $tokenIds, string $reason = 'revoked'): int
    {
        if (! $tokenIds) {
            return 0;
        }
        request()->attributes->set('security.end_reason', $reason);
        $model = self::tokenModel();
        $n = 0;
        foreach ($model::query()->whereIn('id', $tokenIds)->get() as $t) {
            $t->delete();
            $n++;
        }
        // توکن‌هایی که با روش دیگری پاک شده بودند
        DB::table('security_sessions')->whereIn('token_id', $tokenIds)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason, 'updated_at' => now()]);

        return $n;
    }

    /** بستن همهٔ نشست‌های یک کاربر (به‌جز یک توکن اختیاری) */
    public static function revokeUser(int $userId, ?int $exceptTokenId = null, string $reason = 'revoked'): int
    {
        $ids = DB::table('security_sessions')->where('user_id', $userId)->whereNull('ended_at')->whereNotNull('token_id')
            ->when($exceptTokenId, fn ($q) => $q->where('token_id', '<>', $exceptTokenId))->pluck('token_id')->all();

        // توکن‌هایی که ردیف نشست ندارند
        $orphans = self::tokenModel()::query()->where('tokenable_type', (new User)->getMorphClass())->where('tokenable_id', $userId)
            ->when($exceptTokenId, fn ($q) => $q->where('id', '<>', $exceptTokenId))->pluck('id')->all();

        return self::revokeTokens(array_values(array_unique(array_merge($ids, $orphans))), $reason);
    }
}
