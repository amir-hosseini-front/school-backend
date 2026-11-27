<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentFile;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\ContentProgress;
use App\Modules\Content\Support\ContentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** مدیریت محتواهای آموزشی (معلم و مدیر) */
class ItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ContentItem::with(['subject:id,name', 'grade:id,name', 'classroom:id,name'])
            ->withCount(['files', 'progress']);

        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->query('subject_id'));
        }
        if ($request->filled('grade_id')) {
            $query->where('grade_id', $request->query('grade_id'));
        }
        if ($request->has('is_published')) {
            $query->where('is_published', $request->boolean('is_published'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('tags', 'like', "%{$term}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(int $id): JsonResponse
    {
        $item = ContentItem::with(['files', 'subject:id,name', 'grade:id,name', 'classroom:id,name', 'staff:id,first_name,last_name'])
            ->findOrFail($id);

        return response()->json($item);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $item = new ContentItem($data);
        $item->staff_id = ContentAccess::staffId();
        $item->created_by = auth()->id();
        $item->save();

        return response()->json($item->load('files'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = ContentItem::findOrFail($id);
        abort_unless(ContentAccess::canManage($item), 403);

        $item->update($this->validated($request));

        return response()->json($item->fresh(['files']));
    }

    public function destroy(int $id): JsonResponse
    {
        $item = ContentItem::findOrFail($id);
        abort_unless(ContentAccess::canManage($item), 403);

        ContentFile::purge([$item->id]);
        $item->delete();

        return response()->json(null, 204);
    }

    public function publish(int $id): JsonResponse
    {
        $item = ContentItem::findOrFail($id);
        abort_unless(ContentAccess::canManage($item), 403);

        $item->update(['is_published' => ! $item->is_published]);

        return response()->json(['id' => $item->id, 'is_published' => $item->is_published]);
    }

    /** گزارش پیشرفت یک محتوا بین دانش‌آموزان هدف */
    public function progress(int $id): JsonResponse
    {
        $item = ContentItem::findOrFail($id);
        abort_unless(ContentAccess::canManage($item), 403);

        $rows = ContentProgress::with('student:id,first_name,last_name,student_code')
            ->where('item_id', $item->id)
            ->orderByDesc('percent')
            ->get()
            ->map(fn (ContentProgress $p) => [
                'student' => [
                    'id' => $p->student?->id,
                    'full_name' => $p->student?->full_name,
                    'student_code' => $p->student?->student_code,
                ],
                'status' => $p->status,
                'percent' => $p->percent,
                'seconds' => $p->seconds,
                'last_viewed_at' => $p->last_viewed_at?->toIso8601String(),
                'completed_at' => $p->completed_at?->toIso8601String(),
            ]);

        return response()->json([
            'item' => ['id' => $item->id, 'title' => $item->title],
            'summary' => [
                'total' => $rows->count(),
                'completed' => $rows->where('status', 'completed')->count(),
                'average_percent' => $rows->count() ? round($rows->avg('percent'), 1) : null,
            ],
            'students' => $rows->values(),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(ContentItem::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'is_published' => ['nullable', 'boolean'],
            'allow_download' => ['nullable', 'boolean'],
            'tags' => ['nullable', 'string', 'max:300'],
            'cards' => ['nullable', 'array'],
            'cards.*.front' => ['required_with:cards', 'string', 'max:500'],
            'cards.*.back' => ['required_with:cards', 'string', 'max:1000'],
        ]);

        return $data;
    }
}
