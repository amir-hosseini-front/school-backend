<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** اعلان‌های درون‌برنامه و ترجیحات اعلان */
class NotificationController extends Controller
{
    private function mine(Request $request)
    {
        return DB::table('platform_notifications')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): JsonResponse
    {
        $q = $this->mine($request);
        if ($request->boolean('unread')) {
            $q->whereNull('read_at');
        }
        $page = $q->orderByDesc('id')->paginate(min(50, max(5, (int) $request->input('per_page', 20))));

        return response()->json($page->toArray() + ['unread' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    /** سبک‌ترین درخواست برای شمارندهٔ زنگوله (polling) */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $this->mine($request)->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $n = $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['updated' => $n]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->mine($request)->where('id', $id)->delete();

        return response()->json(null, 204);
    }

    public function prefs(Request $request): JsonResponse
    {
        $p = DB::table('platform_notification_prefs')->where('user_id', $request->user()->id)->first();

        return response()->json(['in_app' => (bool) ($p->in_app ?? true), 'sms' => (bool) ($p->sms ?? true), 'email' => (bool) ($p->email ?? false)]);
    }

    public function savePrefs(Request $request): JsonResponse
    {
        $d = $request->validate(['in_app' => ['required', 'boolean'], 'sms' => ['required', 'boolean'], 'email' => ['required', 'boolean']]);
        DB::table('platform_notification_prefs')->updateOrInsert(['user_id' => $request->user()->id], $d + ['updated_at' => now()]);

        return response()->json($d);
    }
}
