<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Support\ErrorRecorder;
use App\Modules\Platform\Support\Health;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** سلامت سامانه و دفتر خطاها */
class HealthController extends Controller
{
    public function health(): JsonResponse
    {
        $bySource = DB::table('platform_error_logs')->where('created_at', '>=', now()->subDay())->groupBy('source')->selectRaw('source, SUM(occurrences) as c')->pluck('c', 'source');

        return response()->json(['checks' => Health::checks(), 'info' => Health::info(), 'errors_24h' => ['backend' => (int) ($bySource['backend'] ?? 0), 'frontend' => (int) ($bySource['frontend'] ?? 0)]]);
    }

    public function errors(Request $request): JsonResponse
    {
        $q = DB::table('platform_error_logs as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id');
        if ($s = $request->input('source')) {
            $q->where('e.source', $s);
        }
        if ($t = trim((string) $request->input('q', ''))) {
            $q->where('e.message', 'like', "%$t%");
        }
        $page = $q->orderByDesc('e.last_seen_at')->select('e.id', 'e.source', 'e.level', 'e.message', 'e.context', 'e.url', 'e.occurrences', 'e.created_at', 'e.last_seen_at', 'u.name as user_name')->paginate(30);
        $page->getCollection()->transform(function ($r) {
            $r->context = $r->context ? json_decode($r->context, true) : null;

            return $r;
        });

        return response()->json($page);
    }

    public function destroy(int $id): JsonResponse
    {
        DB::table('platform_error_logs')->where('id', $id)->delete();

        return response()->json(null, 204);
    }

    public function clear(): JsonResponse
    {
        return response()->json(['deleted' => DB::table('platform_error_logs')->delete()]);
    }

    /** گزارش خطای مرورگر (کاربر واردشده؛ تعداد محدود) */
    public function clientError(Request $request): JsonResponse
    {
        $d = $request->validate(['message' => ['required', 'string', 'max:500'], 'stack' => ['nullable', 'string', 'max:3000'], 'url' => ['nullable', 'string', 'max:250']]);
        ErrorRecorder::record('frontend', 'error', $d['message'], ['where' => mb_substr((string) strtok((string) ($d['stack'] ?? ''), "\n"), 0, 120), 'stack' => $d['stack'] ?? null], $d['url'] ?? null);

        return response()->json(null, 204);
    }
}
