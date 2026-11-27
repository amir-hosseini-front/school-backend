<?php

namespace App\Listeners\Security;

use App\Modules\Security\Http\Middleware\LoginGuard;
use App\Modules\Security\Http\Middleware\SecurityGate;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Settings;
use Illuminate\Routing\Events\RouteMatched;

/**
 * لایهٔ امنیتی بدون تغییر در کنترلر ورود یا فایل‌های راه‌اندازی:
 * لاراول ۱۱+ این شنونده را از پوشهٔ app/Listeners خودکار کشف می‌کند. با هر درخواست API
 *  - هوک ساخت/حذف توکن Sanctum (نشست‌ها و سوابق ورود) را ثبت می‌کند،
 *  - روی مسیر ورود، LoginGuard و روی بقیهٔ مسیرهای API، SecurityGate را اضافه می‌کند.
 * اگر php artisan event:cache استفاده می‌کنید، بعد از نصب یک بار php artisan event:clear بزنید.
 */
class BootSecurity
{
    public function handle(RouteMatched $event): void
    {
        $request = $event->request;
        if (! $request->is('api/*') || $request->isMethod('OPTIONS')) {
            return;
        }
        if (! Settings::ready()) {
            return;
        }

        app()->instance('security.hooked', true);
        SessionTracker::registerHooks();

        $route = $event->route;
        $isLogin = $request->isMethod('POST') && str_ends_with(trim($route->uri(), '/'), 'auth/login');
        $middleware = $isLogin ? LoginGuard::class : SecurityGate::class;

        if (! in_array($middleware, (array) $route->middleware(), true)) {
            $route->middleware($middleware);
        }
    }
}
