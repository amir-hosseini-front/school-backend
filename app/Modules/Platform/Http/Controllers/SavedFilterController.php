<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** فیلترهای ذخیره‌شدهٔ هر کاربر برای صفحه‌های فهرست */
class SavedFilterController extends Controller
{
    private function mine(Request $request)
    {
        return DB::table('platform_saved_filters')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): JsonResponse
    {
        $scope = (string) $request->validate(['scope' => ['required', 'string', 'max:40']])['scope'];
        $rows = $this->mine($request)->where('scope', $scope)->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'payload', 'is_default']);

        return response()->json(['data' => $rows->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'payload' => json_decode($r->payload, true) ?: [], 'is_default' => (bool) $r->is_default])]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['scope' => ['required', 'string', 'max:40'], 'name' => ['required', 'string', 'max:60'], 'payload' => ['required', 'array'], 'is_default' => ['nullable', 'boolean']]);
        abort_if($this->mine($request)->where('scope', $d['scope'])->count() >= 30, 422, 'حداکثر ۳۰ فیلتر ذخیره‌شده برای هر صفحه مجاز است.');
        $payload = array_map(fn ($v) => is_scalar($v) || $v === null ? $v : null, $d['payload']);

        DB::transaction(function () use ($request, $d, $payload, &$id) {
            if (! empty($d['is_default'])) {
                $this->mine($request)->where('scope', $d['scope'])->update(['is_default' => false]);
            }
            $id = DB::table('platform_saved_filters')->updateOrInsert(
                ['user_id' => $request->user()->id, 'scope' => $d['scope'], 'name' => $d['name']],
                ['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'is_default' => ! empty($d['is_default']), 'updated_at' => now(), 'created_at' => now()]
            );
        });

        return response()->json(['saved' => true], 201);
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        $row = $this->mine($request)->where('id', $id)->first();
        abort_unless($row, 404);
        $this->mine($request)->where('scope', $row->scope)->update(['is_default' => false]);
        $this->mine($request)->where('id', $id)->update(['is_default' => ! $row->is_default]);

        return response()->json(['is_default' => ! $row->is_default]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->mine($request)->where('id', $id)->delete();

        return response()->json(null, 204);
    }
}
