<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * هر ماژول یک پوشه در app/Modules است با ساختار:
 *   routes.php            مسیرهای API (با پیشوند api/v1 بارگذاری می‌شود)
 *   module.php            معرفی ماژول: مجوزها و نقش‌های پیش‌فرض
 *   Database/Migrations   مهاجرت‌های دیتابیس
 * ماژول‌های فعال در config/modules.php مشخص می‌شوند.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        foreach (self::modulePaths() as $path) {
            if (is_dir($path.'/Database/Migrations')) {
                $this->loadMigrationsFrom($path.'/Database/Migrations');
            }

            if (is_file($path.'/routes.php') && ! $this->app->routesAreCached()) {
                Route::middleware('api')->prefix('api/v1')->group($path.'/routes.php');
            }
        }
    }

    /** @return string[] */
    public static function modulePaths(): array
    {
        $paths = [];
        foreach (config('modules.enabled', []) as $name) {
            $path = app_path('Modules/'.$name);
            if (is_dir($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /** معرفی همه ماژول‌های فعال (module.php) */
    public static function manifests(): array
    {
        $manifests = [];
        foreach (self::modulePaths() as $path) {
            if (is_file($path.'/module.php')) {
                $manifests[] = require $path.'/module.php';
            }
        }

        return $manifests;
    }
}
