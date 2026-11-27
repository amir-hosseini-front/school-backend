<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\ContentPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** مسیرهای یادگیری (ترتیب مطالعه چند محتوا) */
class PathController extends Controller
{
    public function index(): JsonResponse
    {
        $paths = ContentPath::withCount('items')
            ->with(['items' => fn ($q) => $q->select('content_items.id', 'title')])
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => $paths]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(ContentPath::with('items')->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $path = DB::transaction(function () use ($data) {
            $path = new ContentPath([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
                'grade_id' => $data['grade_id'] ?? null,
                'is_published' => (bool) ($data['is_published'] ?? false),
            ]);
            $path->created_by = auth()->id();
            $path->save();
            $this->sync($path, $data['item_ids'] ?? []);

            return $path;
        });

        return response()->json($path->load('items'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $path = ContentPath::findOrFail($id);
        $data = $this->validated($request);

        DB::transaction(function () use ($path, $data) {
            $path->update([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
                'grade_id' => $data['grade_id'] ?? null,
                'is_published' => (bool) ($data['is_published'] ?? false),
            ]);
            $this->sync($path, $data['item_ids'] ?? []);
        });

        return response()->json($path->fresh('items'));
    }

    public function destroy(int $id): JsonResponse
    {
        ContentPath::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    public function publish(int $id): JsonResponse
    {
        $path = ContentPath::findOrFail($id);
        $path->update(['is_published' => ! $path->is_published]);

        return response()->json(['id' => $path->id, 'is_published' => $path->is_published]);
    }

    // ---------- ابزارها ----------

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'is_published' => ['nullable', 'boolean'],
            'item_ids' => ['nullable', 'array'],
            'item_ids.*' => ['integer', Rule::exists('content_items', 'id')],
        ]);
    }

    private function sync(ContentPath $path, array $itemIds): void
    {
        $pivot = [];
        foreach (array_values(array_unique(array_map('intval', $itemIds))) as $i => $itemId) {
            $pivot[$itemId] = ['sort_order' => $i];
        }

        $path->items()->sync($pivot);
    }
}
