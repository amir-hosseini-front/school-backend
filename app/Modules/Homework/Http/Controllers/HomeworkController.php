<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkFile;
use App\Modules\Homework\Models\HomeworkQuestion;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\Homework\Support\HomeworkAccess;
use App\Modules\Homework\Support\Similarity;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تعریف تکلیف توسط معلم، بررسی پاسخ‌ها، بازخورد، تمدید مهلت و تشخیص شباهت */
class HomeworkController extends Controller
{
    private const WITH = ['classroom:id,name', 'subject:id,name', 'staff:id,first_name,last_name'];

    public function meta(): JsonResponse
    {
        $year = AcademicYear::where('is_current', true)->first(['id', 'title']);
        $staffId = HomeworkAccess::staffId();

        $assignments = ($staffId && $year && ! HomeworkAccess::isManager())
            ? TeachingAssignment::where('staff_id', $staffId)->where('academic_year_id', $year->id)
                ->with(['classroom:id,name,grade_id', 'subject:id,name'])->get(['id', 'classroom_id', 'subject_id'])
            : collect();

        return response()->json(['is_manager' => HomeworkAccess::isManager(), 'academic_year' => $year, 'assignments' => $assignments]);
    }

    public function roster(int $classroomId): JsonResponse
    {
        abort_unless(HomeworkAccess::teaches($classroomId), 403, 'این کلاس به شما تخصیص داده نشده است.');

        return response()->json(['data' => Student::inClassroom($classroomId)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Homework::query()->with(self::WITH)->withCount([
            'submissions as submitted_count' => fn ($q) => $q->whereIn('status', ['submitted', 'reviewed', 'needs_revision']),
        ]);

        if (! HomeworkAccess::isManager()) {
            $query->where('staff_id', HomeworkAccess::staffId() ?? 0);
        }
        foreach (['classroom_id', 'subject_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        if ($request->query('when') === 'upcoming') {
            $query->where('due_at', '>=', now());
        } elseif ($request->query('when') === 'past') {
            $query->where('due_at', '<', now());
        }

        $page = $query->orderByDesc('due_at')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $page->getCollection()->each(fn (Homework $h) => $h->setAttribute('target_count', $h->targetedStudents()->count()));

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $hw = $this->find($id)->load(self::WITH)->load('questions');

        $students = $hw->targetedStudents()->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);
        $subs = HomeworkSubmission::where('homework_id', $hw->id)->get()->keyBy('student_id');
        $fileCounts = HomeworkFile::where('owner_type', 'submission')->whereIn('owner_id', $subs->pluck('id'))
            ->selectRaw('owner_id, COUNT(*) as c')->groupBy('owner_id')->pluck('c', 'owner_id');

        return response()->json([
            'homework' => $hw,
            'files' => HomeworkFile::where('owner_type', 'homework')->where('owner_id', $hw->id)->orderBy('id')->get(),
            'rows' => $students->map(function ($s) use ($subs, $hw, $fileCounts) {
                $sub = $subs->get($s->id);

                return [
                    'student' => $s,
                    'state' => HomeworkAccess::state($hw, $sub),
                    'submission' => $sub ? [
                        'id' => $sub->id,
                        'status' => $sub->status,
                        'answer_text' => $sub->answer_text,
                        'answers' => $sub->answers,
                        'attempts' => $sub->attempts,
                        'submitted_at' => $sub->submitted_at?->toIso8601String(),
                        'is_late' => $sub->is_late,
                        'score' => $sub->score,
                        'feedback' => $sub->feedback,
                        'extension_until' => $sub->extension_until?->toIso8601String(),
                        'files_count' => (int) ($fileCounts[$sub->id] ?? 0),
                    ] : null,
                ];
            })->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $this->validated($request, true);

        $classroom = Classroom::findOrFail($d['classroom_id']);
        if (! HomeworkAccess::teaches($classroom->id, (int) $d['subject_id'])) {
            throw ValidationException::withMessages(['classroom_id' => ['این کلاس و درس به شما تخصیص داده نشده است.']]);
        }

        $staffId = HomeworkAccess::isManager() ? ($d['staff_id'] ?? HomeworkAccess::staffId()) : HomeworkAccess::requireStaffId();
        if (! $staffId) {
            throw ValidationException::withMessages(['staff_id' => ['معلم تکلیف را انتخاب کنید.']]);
        }

        $studentIds = array_values(array_unique($d['student_ids'] ?? []));
        if ($d['target'] === 'students') {
            if (! $studentIds) {
                throw ValidationException::withMessages(['student_ids' => ['دست‌کم یک دانش‌آموز را انتخاب کنید.']]);
            }
            if (Student::whereIn('id', $studentIds)->inClassroom($classroom->id)->count() !== count($studentIds)) {
                throw ValidationException::withMessages(['student_ids' => ['فهرست شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
            }
        }

        $firstDue = $this->due($d);
        $assigned = isset($d['assigned_on']) ? Carbon::parse($d['assigned_on'])->startOfDay() : now()->startOfDay();
        $gapDays = max(0, (int) $assigned->diffInDays($firstDue->copy()->startOfDay(), false));

        // تکالیف تکرارشونده: به ازای هر روز/هفته یک تکلیف مستقل با سررسید جدا
        $dues = [$firstDue];
        if ($d['recurrence'] !== 'none') {
            $until = Carbon::parse($d['recurrence_until'])->endOfDay();
            $step = $d['recurrence'] === 'daily' ? 1 : 7;
            $next = $firstDue->copy()->addDays($step);
            while ($next->lte($until) && count($dues) < 60) {
                $dues[] = $next->copy();
                $next->addDays($step);
            }
        }
        $series = count($dues) > 1 ? (string) Str::uuid() : null;

        $maxScore = $d['kind'] === 'quiz' ? collect($d['questions'])->sum(fn ($q) => (float) ($q['points'] ?? 1)) : ($d['max_score'] ?? null);

        $created = DB::transaction(function () use ($d, $classroom, $staffId, $dues, $assigned, $gapDays, $series, $studentIds, $maxScore) {
            $items = [];
            foreach ($dues as $due) {
                $hw = new Homework($this->fields($d) + ['max_score' => $maxScore, 'due_at' => $due, 'assigned_on' => $due->copy()->subDays($gapDays)->startOfDay()]);
                $hw->academic_year_id = $classroom->academic_year_id;
                $hw->classroom_id = $classroom->id;
                $hw->subject_id = $d['subject_id'];
                $hw->staff_id = $staffId;
                $hw->series_id = $series;
                $hw->save();

                if ($d['target'] === 'students') {
                    $hw->students()->sync($studentIds);
                }
                if ($d['kind'] === 'quiz') {
                    foreach (array_values($d['questions']) as $i => $q) {
                        HomeworkQuestion::create([
                            'homework_id' => $hw->id, 'sort_order' => $i, 'text' => $q['text'],
                            'options' => array_values($q['options']), 'correct_index' => $q['correct_index'], 'points' => $q['points'] ?? 1,
                        ]);
                    }
                }
                $items[] = $hw;
            }

            return $items;
        });

        return response()->json(['id' => $created[0]->id, 'count' => count($created)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $hw = $this->find($id);
        $d = $this->validated($request, false);

        $hw->fill(array_intersect_key($d, array_flip(['title', 'description', 'allow_resubmit', 'remind_hours'])));
        $hw->due_at = $this->due($d);

        if ($hw->kind === 'regular' && array_key_exists('max_score', $d)) {
            $hw->max_score = $d['max_score'];
        }
        $hw->save();

        return response()->json($hw->load(self::WITH));
    }

    public function destroy(int $id): JsonResponse
    {
        $hw = $this->find($id);

        DB::transaction(function () use ($hw) {
            HomeworkFile::purge('submission', HomeworkSubmission::where('homework_id', $hw->id)->pluck('id')->all());
            HomeworkFile::purge('homework', [$hw->id]);
            $hw->delete();
        });

        return response()->json(null, 204);
    }

    /** تصحیح و بازخورد معلم برای پاسخ یک دانش‌آموز */
    public function grade(Request $request, int $submissionId): JsonResponse
    {
        $sub = HomeworkSubmission::with('homework')->findOrFail($submissionId);
        $hw = $sub->homework;
        abort_unless(HomeworkAccess::canManage($hw), 403);
        abort_if($sub->status === 'not_done', 422, 'دانش‌آموز هنوز پاسخی نفرستاده است.');

        $d = $request->validate([
            'status' => ['required', Rule::in(['reviewed', 'needs_revision'])],
            'score' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        if (isset($d['score']) && $hw->max_score !== null && $d['score'] > $hw->max_score + 1e-9) {
            throw ValidationException::withMessages(['score' => ["نمره نمی‌تواند بیشتر از {$hw->max_score} باشد."]]);
        }

        $sub->forceFill([
            'status' => $d['status'],
            'score' => $d['score'] ?? null,
            'feedback' => $d['feedback'] ?? null,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ])->save();

        return response()->json($sub);
    }

    /** فایل‌های پاسخ یک دانش‌آموز (برای معلم) */
    public function submissionFiles(int $submissionId): JsonResponse
    {
        $sub = HomeworkSubmission::with('homework')->findOrFail($submissionId);
        abort_unless(HomeworkAccess::canManage($sub->homework), 403);

        return response()->json(['data' => HomeworkFile::where('owner_type', 'submission')->where('owner_id', $sub->id)->orderBy('id')->get()]);
    }

    /** تمدید مهلت برای یک دانش‌آموز */
    public function extend(Request $request, int $id): JsonResponse
    {
        $hw = $this->find($id);
        $d = $request->validate([
            'student_id' => ['required', 'integer'],
            'until_date' => ['required', 'date'],
            'until_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);

        abort_unless(HomeworkAccess::targetsStudent($hw, (int) $d['student_id']), 422, 'این تکلیف برای این دانش‌آموز تعریف نشده است.');

        $until = Carbon::parse($d['until_date'].' '.($d['until_time'] ?? '23:59'));
        if ($until->lte(now())) {
            throw ValidationException::withMessages(['until_date' => ['مهلت جدید باید در آینده باشد.']]);
        }

        $sub = HomeworkSubmission::firstOrNew(['homework_id' => $hw->id, 'student_id' => $d['student_id']]);
        $sub->forceFill(['extension_until' => $until])->save();

        return response()->json(['extension_until' => $until->toIso8601String()]);
    }

    /** شباهت احتمالی پاسخ‌های متنی */
    public function similarity(Request $request, int $id): JsonResponse
    {
        $hw = $this->find($id);
        $threshold = min(max((float) $request->query('threshold', 0.8), 0.3), 1.0);

        $subs = HomeworkSubmission::where('homework_id', $hw->id)->whereNotNull('answer_text')
            ->whereIn('status', ['submitted', 'reviewed', 'needs_revision'])->get(['student_id', 'answer_text']);

        $names = Student::whereIn('id', $subs->pluck('student_id'))->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $pairs = Similarity::pairs($subs->pluck('answer_text', 'student_id')->all(), $threshold);

        return response()->json([
            'threshold' => $threshold,
            'checked' => $subs->count(),
            'pairs' => array_map(fn ($p) => [
                'a' => $names[$p['a']]->full_name ?? '#'.$p['a'],
                'a_id' => $p['a'],
                'b' => $names[$p['b']]->full_name ?? '#'.$p['b'],
                'b_id' => $p['b'],
                'score' => $p['score'],
            ], $pairs),
        ]);
    }

    // ---------- ابزارها ----------

    private function find(int $id): Homework
    {
        $hw = Homework::findOrFail($id);
        abort_unless(HomeworkAccess::canManage($hw), 403, 'دسترسی به این تکلیف مجاز نیست.');

        return $hw;
    }

    private function due(array $d): Carbon
    {
        return Carbon::parse($d['due_date'].' '.($d['due_time'] ?? '23:59'));
    }

    private function fields(array $d): array
    {
        return array_intersect_key($d, array_flip(['title', 'description', 'kind', 'allow_resubmit', 'target', 'recurrence', 'remind_hours']))
            + ['allow_resubmit' => true, 'remind_hours' => 24, 'recurrence' => 'none', 'kind' => 'regular', 'target' => 'class'];
    }

    private function validated(Request $request, bool $creating): array
    {
        $school = SchoolContext::id();

        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'due_date' => ['required', 'date'],
            'due_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'max_score' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'allow_resubmit' => ['boolean'],
            'remind_hours' => ['nullable', 'integer', 'min:0', 'max:168'],
        ];

        if ($creating) {
            $rules += [
                'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
                'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
                'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
                'kind' => ['required', Rule::in(['regular', 'quiz'])],
                'assigned_on' => ['nullable', 'date'],
                'target' => ['required', Rule::in(['class', 'students'])],
                'student_ids' => ['nullable', 'array', 'max:200'],
                'student_ids.*' => ['integer'],
                'recurrence' => ['required', Rule::in(['none', 'daily', 'weekly'])],
                'recurrence_until' => ['required_unless:recurrence,none', 'nullable', 'date', 'after_or_equal:due_date'],
                'questions' => ['required_if:kind,quiz', 'nullable', 'array', 'max:50'],
                'questions.*.text' => ['required', 'string', 'max:2000'],
                'questions.*.options' => ['required', 'array', 'min:2', 'max:6'],
                'questions.*.options.*' => ['required', 'string', 'max:500'],
                'questions.*.correct_index' => ['required', 'integer', 'min:0', 'max:5'],
                'questions.*.points' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            ];
        }

        $d = $request->validate($rules);

        foreach ($d['questions'] ?? [] as $i => $q) {
            if ($q['correct_index'] >= count($q['options'])) {
                throw ValidationException::withMessages(["questions.{$i}.correct_index" => ['گزینه صحیح باید یکی از گزینه‌ها باشد.']]);
            }
        }

        return $d;
    }
}
