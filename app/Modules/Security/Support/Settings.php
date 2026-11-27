<?php

namespace App\Modules\Security\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** تنظیمات امنیتی = پیش‌فرض‌های config/security.php ⊕ ردیف سراسری ⊕ ردیف مدرسه */
final class Settings
{
    /** گروه‌هایی که فقط در تنظیمات سراسری اثر دارند */
    public const GLOBAL_ONLY = ['lockout', 'backup', 'recovery'];

    private static ?bool $ready = null;

    public static function defaults(): array
    {
        return (array) config('security.defaults');
    }

    /** آیا جدول‌های ماژول ساخته شده‌اند؟ (تا قبل از migrate هیچ کاری نکنیم) */
    public static function ready(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }

        try {
            if (Cache::get('security.ready')) {
                return self::$ready = true;
            }
            $ok = Schema::hasTable('security_sessions') && Schema::hasTable('security_login_logs') && Schema::hasTable('security_settings');
            if ($ok) {
                Cache::put('security.ready', true, 3600);
            }

            return self::$ready = $ok;
        } catch (\Throwable) {
            return self::$ready = false;
        }
    }

    public static function raw(?int $schoolId): array
    {
        $key = 'security.settings.'.($schoolId ?: 'global');

        return Cache::remember($key, 120, function () use ($schoolId) {
            $q = DB::table('security_settings');
            $schoolId ? $q->where('school_id', $schoolId) : $q->whereNull('school_id');
            $json = $q->value('data');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
    }

    public static function global(): array
    {
        return self::merge(self::defaults(), self::raw(null));
    }

    public static function for(?int $schoolId): array
    {
        $all = self::global();
        if (! $schoolId) {
            return $all;
        }
        $own = self::raw($schoolId);
        foreach (self::GLOBAL_ONLY as $g) {
            unset($own[$g]);
        }

        return self::merge($all, $own);
    }

    public static function save(?int $schoolId, array $data): void
    {
        if ($schoolId) {
            foreach (self::GLOBAL_ONLY as $g) {
                unset($data[$g]);
            }
        }
        $merged = self::merge(self::raw($schoolId), $data);
        DB::table('security_settings')->updateOrInsert(
            ['school_id' => $schoolId],
            ['data' => json_encode($merged, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]
        );
        Cache::forget('security.settings.'.($schoolId ?: 'global'));
    }

    /** ادغام بازگشتی؛ فهرست‌ها (آرایهٔ ایندکسی) جایگزین می‌شوند، نه ادغام */
    public static function merge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            if (is_array($v) && isset($base[$k]) && is_array($base[$k]) && ! array_is_list($v) && ! array_is_list($base[$k])) {
                $base[$k] = self::merge($base[$k], $v);
            } else {
                $base[$k] = $v;
            }
        }

        return $base;
    }
}
