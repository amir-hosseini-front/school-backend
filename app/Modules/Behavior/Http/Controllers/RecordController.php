<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\BehaviorPlan;
use App\Modules\Behavior\Models\BehaviorRecord;
use App\Modules\Behavior\Models\BehaviorType;
use App\Modules\Behavior\Support\BehaviorAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ثبت و مشاهده رویدادهای رفتاری (تشویق/تذکر/تخلف) */
class RecordController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = BehaviorRecord::with(['student:id,first_name,last_name,student_code', 'type:id,name,kind']);

        if (! BehaviorAccess::canSeeConfidential()) {
            $query->where('is_confidential', false);
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }
        if ($request->filled('from')) {
            $query->whereDate('occurred_on', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('occurred_on', '<=', $request->query('to'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('occurred_on')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $type = ! empty($data['type_id']) ? BehaviorType::find($data['type_id']) : null;
        $confidential = (bool) ($data['is_confidential'] ?? false);
        abort_if($confidential && ! BehaviorAccess::canSeeConfidential(), 403, 'ثبت گزارش محرمانه فقط برای مشاور و مدیر مجاز است.');

        $record = new BehaviorRecord($data);
        if ($type) {
            $record->kind = $type->kind;
            $record->points = $data['points'] ?? $type->points;
        }
        $record->staff_id = BehaviorAccess::staffId();
        $record->created_by = auth()->id();
        $record->save();

        return response()->json($record->load(['student:id,first_name,last_name', 'type:id,name']), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $record = BehaviorRecord::findOrFail($id);
        abort_unless(BehaviorAccess::isManager() || (int) $record->staff_id === (int) BehaviorAccess::staffId(), 403);

        $data = $this->validated($request);
        if (! empty($data['is_confidential'])) {
            abort_unless(BehaviorAccess::canSeeConfidential(), 403);
        }
        $type = ! empty($data['type_id']) ? BehaviorType::find($data['type_id']) : null;
        if ($type) {
            $data['kind'] = $type->kind;
        }

        $record->update($data);

        return response()->json($record->fresh(['student:id,first_name,last_name', 'type:id,name']));
    }

    public function destroy(int $id): JsonResponse
    {
        $record = BehaviorRecord::findOrFail($id);
        abort_unless(BehaviorAccess::isManager() || (int) $record->staff_id === (int) BehaviorAccess::staffId(), 403);

        $record->delete();

        return response()->json(null, 204);
    }

    /** خلاصه رفتار و برنامه‌های دانش‌آموز (مدیر/معلم/مشاور) */
    public function summary(int $studentId): JsonResponse
    {
        $student = \App\Modules\Students\Models\Student::findOrFail($studentId);
        abort_unless(BehaviorAccess::canAccess($student), 403);

        $query = BehaviorRecord::where('student_id', $student->id);
        if (! BehaviorAccess::canSeeConfidential()) {
            $query->where('is_confidential', false);
        }

        $from = Carbon::today()->subDays(30);
        $recent = (clone $query)->whereDate('occurred_on', '>=', $from);

        return response()->json([
            'student' => ['id' => $student->id, 'full_name' => $student->full_name, 'student_code' => $student->student_code],
            'totals' => [
                'points' => (int) (clone $query)->sum('points'),
                'praise' => (clone $query)->where('kind', 'praise')->count(),
                'warnings' => (clone $query)->whereIn('kind', ['warning', 'violation'])->count(),
                'records' => (clone $query)->count(),
            ],
            'last30' => [
                'points' => (int) (clone $recent)->sum('points'),
                'warnings' => (clone $recent)->whereIn('kind', ['warning', 'violation'])->count(),
                'praise' => (clone $recent)->where('kind', 'praise')->count(),
            ],
        ]);
    }

    /** پنل والدین/دانش‌آموز: رفتار قابل نمایش + برنامه‌های اصلاح رفتار */
    public function my(Request $request): JsonResponse
    {
        $student = BehaviorAccess::requireStudent($request->query('student_id'));

        $records = BehaviorRecord::where('student_id', $student->id)
            ->where('visible_to_guardian', true)
            ->where('is_confidential', false)
            ->orderByDesc('occurred_on')
            ->limit(100)
            ->get()
            ->map(fn (BehaviorRecord $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'title' => $r->title,
                'description' => $r->description,
                'points' => $r->points,
                'occurred_on' => $r->occurred_on?->format('Y-m-d'),
            ]);

        $plans = BehaviorPlan::with('goals')
            ->where('student_id', $student->id)
            ->where('visible_to_guardian', true)
            ->orderByDesc('id')
            ->get()
            ->map(function (BehaviorPlan $p) {
                $goals = $p->goals;
                $avg = $goals->count() ? round($goals->avg('progress')) : null;

                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'description' => $p->description,
                    'start_on' => $p->start_on?->format('Y-m-d'),
                    'end_on' => $p->end_on?->format('Y-m-d'),
                    'status' => $p->status,
                    'progress' => (int) $avg,
                    'goals' => $goals->map(fn ($g) => [
                        'id' => $g->id,
                        'title' => $g->title,
                        'progress' => $g->progress,
                        'status' => $g->status,
                    ])->values(),
                ];
            });

        $totals = BehaviorRecord::where('student_id', $student->id)
            ->where('visible_to_guardian', true)
            ->where('is_confidential', false)
            ->selectRaw("SUM(CASE WHEN kind = 'praise' THEN 1 ELSE 0 END) as praise, SUM(CASE WHEN kind IN ('warning','violation') THEN 1 ELSE 0 END) as warnings, SUM(points) as points")
            ->first();

        return response()->json([
            'student' => ['id' => $student->id, 'full_name' => $student->full_name],
            'totals' => [
                'praise' => (int) ($totals->praise ?? 0),
                'warnings' => (int) ($totals->warnings ?? 0),
                'points' => (int) ($totals->points ?? 0),
            ],
            'records' => $records,
            'plans' => $plans,
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'type_id' => ['nullable', 'integer', 'exists:behavior_types,id'],
            'occurred_on' => ['required', 'date'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'points' => ['nullable', 'integer', 'min:-100', 'max:100'],
            'visible_to_guardian' => ['nullable', 'boolean'],
            'is_confidential' => ['nullable', 'boolean'],
        ]);
    }
}
