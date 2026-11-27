<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Support\PSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** سیاست فایل‌های آپلودی: سقف حجم، پسوند مجاز، و ممنوعیت همیشگی پسوندهای اجرایی */
class UploadPolicy
{
    public function handle(Request $request, Closure $next)
    {
        $files = [];
        $all = $request->allFiles(); // array_walk_recursive نیاز به متغیر دارد، نه نتیجهٔ تابع
        array_walk_recursive($all, function ($f) use (&$files) {
            if ($f instanceof UploadedFile) {
                $files[] = $f;
            }
        });
        if (! $files) {
            return $next($request);
        }

        $cfg = PSettings::for($request->user()->school_id ?? null)['uploads'];
        $max = max(1, (int) $cfg['max_mb']);
        $allowed = array_map('strtolower', (array) ($cfg['allowed_ext'] ?? []));
        $blocked = (array) config('platform.blocked_ext');

        foreach ($files as $f) {
            $name = (string) $f->getClientOriginalName();
            if (! $f->isValid()) {
                return $this->fail('بارگذاری فایل «'.$name.'» ناقص بود یا از سقف سرور بزرگ‌تر است.');
            }
            // shell.php.jpg هم رد می‌شود: هر بخش نام بین نقطه‌ها بررسی می‌شود
            $parts = array_slice(explode('.', strtolower($name)), 1);
            if (array_intersect($parts, $blocked)) {
                return $this->fail('نوع فایل «'.$name.'» به‌دلایل امنیتی مجاز نیست.');
            }
            $ext = strtolower($f->getClientOriginalExtension());
            if ($allowed && ! in_array($ext, $allowed, true)) {
                return $this->fail('پسوند فایل «'.$name.'» مجاز نیست. پسوندهای مجاز: '.implode('، ', $allowed));
            }
            if ($f->getSize() > $max * 1048576) {
                return $this->fail('حجم فایل «'.$name.'» بیش از '.$max.' مگابایت است.');
            }
        }

        return $next($request);
    }

    private function fail(string $message)
    {
        return response()->json(['message' => $message, 'code' => 'upload_rejected'], 422);
    }
}
