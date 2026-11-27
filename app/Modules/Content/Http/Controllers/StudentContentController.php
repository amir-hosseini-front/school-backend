<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentFile;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Models\ContentPath;
use App\Modules\Content\Models\ContentProgress;
use App\Modules\Content\Support\ContentAccess;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** پنل دانش‌آموز/والدین: منابع درسی، مسیر یادگیری و ثبت پیشرفت */
class StudentContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $student = ContentAccess::requireStudent($request->query('student_id'));

        $query = ContentItem::with(['subject:id,name', 'grade:id,name'])
            ->withCount('files');
        ContentAccess::scopeForStudent($query, $student);

        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->query('subject_id'));
        }
        if ($request->filled('status')) {
            $status = $request->query('status');
            if ($status === 'completed') {
                $query->whereHas('progress', fn ($p) => $p->where('student_id', $student->id)->where('status', 'completed'));
            } elseif ($status === 'in_progress') {
                $query->whereHas('progress', fn ($p) => $p->where('student_id', $student->id)->where('status', 'in_progress'));
            } elseif ($status === 'not_started') {
                $query->whereDoesntHave('progress', fn ($p) => $p->where('student_id', $student->id));
            }
        }

        $items = $query->orderByDesc('id')->limit(300)->get();
        $progress = ContentProgress::where('student_id', $student->id)
            ->whereIn('item_id', $items->pluck('id'))
            ->get()->keyBy('item_id');

        return response()->json([
            'student' => $this->studentBrief($student),
            'data' => $items->map(fn (ContentItem $i) => $this->itemPayload($i, $progress->get($i->id)))->values(),
            'summary' => $this->summaryFor($student, $items, $progress),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $student = ContentAccess::requireStudent($request->query('student_id'));
        $item = ContentItem::with(['files', 'subject:id,name', 'grade:id,name'])->findOrFail($id);
        abort_unless(ContentAccess::visibleTo($item, $student), 403, 'این محتوا برای شما منتشر نشده است.');

        $progress = ContentProgress::firstOrCreate(
            ['item_id' => $item->id, 'student_id' => $student->id],
            ['school_id' => $item->school_id, 'status' => 'in_progress', 'percent' => 0],
        );
        $progress->forceFill(['last_viewed_at' => now()])->save();

        return response()->json([
            'student' => $this->studentBrief($student),
            'item' => [
                ...$this->itemPayload($item, $progress),
                'description' => $item->description,
                'cards' => $item->cards ?? [],
                'files' => $item->files->map(fn (ContentFile $f) => [
                    'id' => $f->id,
                    'name' => $f->original_name ?: ($f->url ? 'لینک بیرونی' : 'فایل'),
                    'is_link' => (bool) $f->url,
                    'url' => $f->url,
                    'mime' => $f->mime,
                    'size' => $f->size,
                    'downloadable' => (bool) $f->path && $item->allow_download,
                ])->values(),
            ],
        ]);
    }

    /** ثبت پیشرفت مطالعه (درصد و زمان) */
    public function progress(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer'],
            'percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'completed' => ['nullable', 'boolean'],
        ]);

        $student = ContentAccess::requireStudent($data['student_id'] ?? null);
        $item = ContentItem::findOrFail($id);
        abort_unless(ContentAccess::visibleTo($item, $student), 403);

        $progress = ContentProgress::firstOrNew(['item_id' => $item->id, 'student_id' => $student->id]);
        $progress->school_id = $item->school_id;

        $percent = $data['percent'] ?? $progress->percent ?? 0;
        if (! empty($data['completed'])) {
            $percent = 100;
        }

        $progress->percent = max((int) $progress->percent, (int) $percent);
        $progress->seconds = (int) $progress->seconds + (int) ($data['seconds'] ?? 0);
        $progress->last_viewed_at = now();

        if ($progress->percent >= 100) {
            $progress->status = 'completed';
            $progress->completed_at ??= now();
        } else {
            $progress->status = 'in_progress';
        }

        $progress->save();

        return response()->json([
            'item_id' => $item->id,
            'status' => $progress->status,
            'percent' => $progress->percent,
            'seconds' => $progress->seconds,
        ]);
    }

    /** مسیرهای یادگیری منتشرشده برای پایه دانش‌آموز، به‌همراه پیشرفت */
    public function paths(Request $request): JsonResponse
    {
        $student = ContentAccess::requireStudent($request->query('student_id'));

        $paths = ContentPath::with(['items' => fn ($q) => $q->with('subject:id,name')])
            ->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('grade_id')->orWhere('grade_id', $student->current_grade_id))
            ->orderByDesc('id')
            ->get();

        $progress = ContentProgress::where('student_id', $student->id)->get()->keyBy('item_id');

        return response()->json([
            'student' => $this->studentBrief($student),
            'data' => $paths->map(function (ContentPath $path) use ($progress) {
                $items = $path->items->map(fn (ContentItem $i) => $this->itemPayload($i, $progress->get($i->id)))->values();
                $done = $items->where('progress.status', 'completed')->count();

                return [
                    'id' => $path->id,
                    'title' => $path->title,
                    'description' => $path->description,
                    'items' => $items,
                    'total' => $items->count(),
                    'completed' => $done,
                    'percent' => $items->count() ? round(($done / $items->count()) * 100) : 0,
                ];
            })->values(),
        ]);
    }

    // ---------- ابزارها ----------

    private function studentBrief(Student $s): array
    {
        return [
            'id' => $s->id,
            'full_name' => $s->full_name,
            'student_code' => $s->student_code,
            'classroom' => $s->classroom?->name,
        ];
    }

    private function itemPayload(ContentItem $item, ?ContentProgress $progress): array
    {
        return [
            'id' => $item->id,
            'kind' => $item->kind,
            'title' => $item->title,
            'subject' => $item->subject?->name,
            'grade' => $item->grade?->name,
            'allow_download' => (bool) $item->allow_download,
            'files_count' => $item->files_count ?? $item->files()->count(),
            'progress' => [
                'status' => $progress?->status ?? 'not_started',
                'percent' => $progress?->percent ?? 0,
            ],
        ];
    }

    private function summaryFor(Student $student, $items, $progress): array
    {
        $ids = $items->pluck('id');

        return [
            'total' => $items->count(),
            'completed' => $progress->filter(fn ($p) => $p->status === 'completed' && $ids->contains($p->item_id))->count(),
            'in_progress' => $progress->filter(fn ($p) => $p->status === 'in_progress' && $ids->contains($p->item_id))->count(),
        ];
    }
}
