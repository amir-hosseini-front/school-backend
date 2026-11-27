<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Support\PSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** تنظیمات فایل و آپلود + مصرف فضا */
class SettingsController extends Controller
{
    private function usage(): array
    {
        return Cache::remember('platform.storage_usage', 600, function () {
            $bytes = 0;
            $files = 0;
            try {
                foreach (Storage::disk('local')->allFiles() as $f) {
                    $bytes += Storage::disk('local')->size($f);
                    $files++;
                }
            } catch (\Throwable) {
            }

            return ['bytes' => $bytes, 'files' => $files];
        });
    }

    public function show(Request $request): JsonResponse
    {
        $sid = $request->user()->school_id;

        return response()->json([
            'settings' => PSettings::for($sid),
            'blocked_ext' => config('platform.blocked_ext'),
            'php_limit_mb' => (int) (min($this->bytes(ini_get('upload_max_filesize')), $this->bytes(ini_get('post_max_size'))) / 1048576),
            'usage' => $this->usage(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $d = $request->validate([
            'uploads.max_mb' => ['required', 'integer', 'min:1', 'max:200'],
            'uploads.allowed_ext' => ['present', 'array', 'max:60'],
            'uploads.allowed_ext.*' => ['string', 'max:10', 'regex:/^[a-z0-9]+$/i'],
            'display.currency' => ['nullable', 'in:toman,rial'],
        ]);
        $blocked = (array) config('platform.blocked_ext');
        $d['uploads']['allowed_ext'] = array_values(array_diff(array_unique(array_map('strtolower', $d['uploads']['allowed_ext'])), $blocked));
        if (empty($d['display']['currency'])) {
            unset($d['display']);
        }
        PSettings::save($request->user()->school_id, $d);

        return response()->json(['settings' => PSettings::for($request->user()->school_id)]);
    }

    private function bytes(string|false $v): int
    {
        $v = trim((string) $v);
        $n = (int) $v;
        $u = strtolower(substr($v, -1));

        return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
    }
}
