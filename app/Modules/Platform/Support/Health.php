<?php

namespace App\Modules\Platform\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** بررسی سلامت سامانه برای صفحهٔ «سلامت و خطاها» */
final class Health
{
    private static function c(string $key, string $title, string $status, string $detail): array
    {
        return compact('key', 'title', 'status', 'detail');
    }

    public static function checks(): array
    {
        $out = [];

        try {
            $t = microtime(true);
            DB::select('select 1');
            $ms = (int) round((microtime(true) - $t) * 1000);
            $out[] = self::c('db', 'اتصال پایگاه‌داده', $ms < 300 ? 'ok' : 'warn', 'پاسخ در '.$ms.' میلی‌ثانیه ('.DB::getDriverName().')');
        } catch (\Throwable $e) {
            $out[] = self::c('db', 'اتصال پایگاه‌داده', 'fail', mb_substr($e->getMessage(), 0, 150));
        }

        try {
            $disk = Storage::disk('local');
            $probe = '.health-'.uniqid();
            $disk->put($probe, '1');
            $disk->delete($probe);
            $out[] = self::c('storage', 'نوشتن در فضای ذخیره‌سازی', 'ok', 'storage قابل نوشتن است.');
        } catch (\Throwable $e) {
            $out[] = self::c('storage', 'نوشتن در فضای ذخیره‌سازی', 'fail', mb_substr($e->getMessage(), 0, 150));
        }

        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free !== false && $total) {
            $pct = (int) round($free / $total * 100);
            $out[] = self::c('disk', 'فضای آزاد دیسک', $pct < 5 ? 'fail' : ($pct < 15 ? 'warn' : 'ok'), $pct.'٪ آزاد ('.round($free / 1073741824, 1).' گیگابایت)');
        }

        $hb = (int) Cache::get('security.heartbeat', 0);
        $alive = $hb && now()->timestamp - $hb < 300;
        $out[] = self::c('cron', 'زمان‌بند (cron)', $alive ? 'ok' : 'warn', $alive ? 'فعال' : 'ضربان زمان‌بند دیده نشد؛ * * * * * php artisan schedule:run');

        try {
            $pending = DB::table('notification_outbox')->where('status', 'pending')->count();
            $old = DB::table('notification_outbox')->where('status', 'pending')->where('created_at', '<', now()->subHours(6))->count();
            $out[] = self::c('outbox', 'صف پیامک/ایمیل', $old ? 'warn' : 'ok', $pending.' در انتظار ارسال'.($old ? ' ('.$old.' مورد بیش از ۶ ساعت مانده؛ ارسال‌کنندهٔ پیامک فعال است؟)' : ''));
        } catch (\Throwable) {
        }

        try {
            if (Schema::hasTable('failed_jobs')) {
                $failed = DB::table('failed_jobs')->count();
                $out[] = self::c('jobs', 'کارهای ناموفق صف', $failed ? 'warn' : 'ok', $failed.' مورد');
            }
        } catch (\Throwable) {
        }

        $tz = (string) config('app.timezone');
        $out[] = self::c('tz', 'منطقهٔ زمانی سرور', $tz === 'Asia/Tehran' ? 'ok' : 'warn', $tz.($tz === 'Asia/Tehran' ? '' : ' — برای زمان درست حضور و غیاب و برنامه، APP_TIMEZONE=Asia/Tehran بگذارید.'));

        $lim = (int) (min(self::bytes(ini_get('upload_max_filesize')), self::bytes(ini_get('post_max_size'))) / 1048576);
        $cfg = (int) PSettings::for(null)['uploads']['max_mb'];
        $out[] = self::c('upload', 'سقف آپلود PHP', $lim >= $cfg ? 'ok' : 'warn', 'PHP: '.$lim.' مگابایت | تنظیم سامانه: '.$cfg.' مگابایت'.($lim < $cfg ? ' (سقف PHP کمتر است؛ upload_max_filesize و post_max_size را بالا ببرید)' : ''));

        $err = DB::table('platform_error_logs')->where('created_at', '>=', now()->subDay())->count();
        $out[] = self::c('errors', 'خطاهای ۲۴ ساعت اخیر', $err > 50 ? 'fail' : ($err > 0 ? 'warn' : 'ok'), $err.' خطای ثبت‌شده');

        return $out;
    }

    private static function bytes(string|false $v): int
    {
        $v = trim((string) $v);
        $n = (int) $v;
        $u = strtolower(substr($v, -1));

        return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
    }

    public static function info(): array
    {
        return ['php' => PHP_VERSION, 'laravel' => app()->version(), 'env' => app()->environment(), 'timezone' => config('app.timezone'), 'locale' => config('app.locale'), 'time' => now()->toIso8601String()];
    }
}
