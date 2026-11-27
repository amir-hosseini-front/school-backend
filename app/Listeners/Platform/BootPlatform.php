<?php

namespace App\Listeners\Platform;

use App\Modules\Platform\Http\Middleware\Idempotency;
use App\Modules\Platform\Http\Middleware\UploadPolicy;
use App\Modules\Platform\Support\PSettings;
use Illuminate\Routing\Events\RouteMatched;

/** روی مسیرهای نوشتن API، سیاست آپلود و تکرار امن (Idempotency) را خودکار اضافه می‌کند (کشف خودکار رویداد لاراول). */
class BootPlatform
{
    public function handle(RouteMatched $event): void
    {
        $request = $event->request;
        if (! $request->is('api/*') || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) || ! PSettings::ready()) {
            return;
        }

        app()->instance('platform.hooked', true);
        $route = $event->route;
        $have = (array) $route->middleware();
        if (! in_array(UploadPolicy::class, $have, true)) {
            $route->middleware(UploadPolicy::class);
        }
        if ($request->hasHeader('X-Idempotency-Key') && ! in_array(Idempotency::class, $have, true)) {
            $route->middleware(Idempotency::class);
        }
    }
}
