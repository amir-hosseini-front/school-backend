<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\BehaviorType;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** انواع رویدادهای رفتاری (تشویق، تذکر، تخلف، یادداشت) */
class TypeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => BehaviorType::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $data = $this->validated($request);
        $type = BehaviorType::create($data);

        return response()->json($type, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $type = BehaviorType::findOrFail($id);
        $type->update($this->validated($request));

        return response()->json($type->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        $type = BehaviorType::withCount('records')->findOrFail($id);
        abort_if($type->records_count > 0, 409, 'برای این نوع رویداد ثبت شده است؛ به‌جای حذف، آن را غیرفعال کنید.');

        $type->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(BehaviorType::KINDS)],
            'severity' => ['nullable', 'integer', 'min:1', 'max:5'],
            'points' => ['nullable', 'integer', 'min:-100', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
    }
}
