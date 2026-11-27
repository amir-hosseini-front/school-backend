<?php

namespace App\Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * تکرار امن درخواست‌های نوشتن (همگام‌سازی آفلاین یا اینترنت ناپایدار):
 * اگر هدر X-Idempotency-Key تکراری بیاید، پاسخ قبلی بدون اجرای دوباره برمی‌گردد.
 */
class Idempotency
{
    public function handle(Request $request, Closure $next)
    {
        $key = (string) $request->header('X-Idempotency-Key', '');
        $user = $request->user();
        if ($key === '' || ! $user || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $ck = 'idem.'.$user->id.'.'.sha1($key.'|'.$request->method().'|'.$request->path());
        if ($hit = Cache::get($ck)) {
            return response()->json($hit['body'], $hit['status'], ['X-Idempotent-Replay' => '1']);
        }
        // درخواست هم‌زمان با همان کلید: یکی اجرا می‌شود، دیگری ۴۰۹ می‌گیرد و بعداً دوباره می‌فرستد
        if (! Cache::add($ck.'.lock', 1, 30)) {
            return response()->json(['message' => 'درخواست مشابه در حال پردازش است.'], 409);
        }

        try {
            $response = $next($request);
        } finally {
            Cache::forget($ck.'.lock');
        }

        if ($response instanceof JsonResponse && $response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            Cache::put($ck, ['status' => $response->getStatusCode(), 'body' => $response->getData(true)], now()->addHours((int) config('platform.idempotency_hours', 24)));
        }

        return $response;
    }
}
