<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Support\PSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** تنظیمات نمایش عمومی (واحد پول) برای همهٔ کاربران */
class DisplayController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(PSettings::for($request->user()->school_id)['display']);
    }
}
