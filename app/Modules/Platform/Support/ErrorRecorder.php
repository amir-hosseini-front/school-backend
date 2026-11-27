<?php

namespace App\Modules\Platform\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** ثبت خطاها (تکراری‌ها با fingerprint یکی و شمرده می‌شوند). هیچ‌وقت خطا پرتاب نمی‌کند. */
final class ErrorRecorder
{
    private static bool $busy = false;

    public static function record(string $source, string $level, string $message, array $context = [], ?string $url = null): void
    {
        if (self::$busy || ! PSettings::ready()) {
            return;
        }
        self::$busy = true;
        try {
            $message = mb_substr($message, 0, 500);
            $fp = sha1($source.'|'.preg_replace('/\d+/', '#', $message).'|'.($context['where'] ?? ''));
            $existing = DB::table('platform_error_logs')->where('fingerprint', $fp)->where('created_at', '>=', now()->subDay())->first(['id']);
            if ($existing) {
                DB::table('platform_error_logs')->where('id', $existing->id)->update(['occurrences' => DB::raw('occurrences + 1'), 'last_seen_at' => now()]);

                return;
            }
            $cli = app()->runningInConsole();
            $user = Auth::user();
            DB::table('platform_error_logs')->insert([
                'school_id' => $user->school_id ?? null, 'user_id' => $user->id ?? null, 'source' => $source, 'level' => $level, 'fingerprint' => $fp,
                'message' => $message, 'context' => $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'url' => $url ?? ($cli ? null : mb_substr((string) request()->fullUrl(), 0, 250)),
                'ip' => $cli ? null : request()->ip(), 'user_agent' => $cli ? null : mb_substr((string) request()->userAgent(), 0, 250),
                'created_at' => now(), 'last_seen_at' => now(),
            ]);
        } catch (\Throwable) {
            // ثبت خطا نباید خودش خطا بسازد
        } finally {
            self::$busy = false;
        }
    }
}
