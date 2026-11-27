<?php

namespace App\Modules\Platform\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** تنظیمات پلتفرم = پیش‌فرض config/platform.php ⊕ ردیف سراسری ⊕ ردیف مدرسه */
final class PSettings
{
    private static ?bool $ready = null;

    public static function ready(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            if (Cache::get('platform.ready')) {
                return self::$ready = true;
            }
            $ok = Schema::hasTable('platform_settings') && Schema::hasTable('platform_error_logs');
            if ($ok) {
                Cache::put('platform.ready', true, 3600);
            }

            return self::$ready = $ok;
        } catch (\Throwable) {
            return self::$ready = false;
        }
    }

    public static function raw(?int $schoolId): array
    {
        return Cache::remember('platform.settings.'.($schoolId ?: 'global'), 120, function () use ($schoolId) {
            $q = DB::table('platform_settings');
            $schoolId ? $q->where('school_id', $schoolId) : $q->whereNull('school_id');
            $json = $q->value('data');

            return $json ? (json_decode($json, true) ?: []) : [];
        });
    }

    public static function for(?int $schoolId): array
    {
        $all = self::merge((array) config('platform.defaults'), self::raw(null));

        return $schoolId ? self::merge($all, self::raw($schoolId)) : $all;
    }

    public static function save(?int $schoolId, array $data): void
    {
        DB::table('platform_settings')->updateOrInsert(
            ['school_id' => $schoolId],
            ['data' => json_encode(self::merge(self::raw($schoolId), $data), JSON_UNESCAPED_UNICODE), 'updated_at' => now()]
        );
        Cache::forget('platform.settings.'.($schoolId ?: 'global'));
    }

    public static function merge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            $base[$k] = (is_array($v) && isset($base[$k]) && is_array($base[$k]) && ! array_is_list($v) && ! array_is_list($base[$k])) ? self::merge($base[$k], $v) : $v;
        }

        return $base;
    }
}
