<?php

namespace App\Modules\OnlineExam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamAnswer;
use App\Modules\OnlineExam\Models\ExamAttempt;
use App\Modules\OnlineExam\Models\ExamQuestion;
use App\Modules\OnlineExam\Models\Question;
use App\Modules\OnlineExam\Support\ExamAccess;
use App\Modules\OnlineExam\Support\ExamEngine;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تعریف آزمون، انتخاب سؤال از بانک، تصحیح دستی و تحلیل نتایج (معلم/مدیر) */
class ExamController extends Controller
{
    private const WITH = ['classroom:id,name', 'subject:id,name', 'staff:id,first_name,last_name'];

    public function meta(): JsonResponse
    {
        $year = AcademicYear::where('is_current', true)->first(['id', 'title']);
        $staffId = ExamAccess::staffId();

        $assignments = ($staffId && $year && ! ExamAccess::isManager())
            ? TeachingAssignment::where('staff_id', $staffId)->where('academic_year_id', $year->id)
                ->with(['classroom:id,name,grade_id', 'subject:id,name'])->get(['id', 'classroom_id', 'subject_id'])
            : collect();

        return response()->json(['is_manager' => ExamAccess::isManager(), 'academic_year' => $year, 'assignments' => $assignments]);
    }

    public function roster(int $classroomId): JsonResponse
    {
        abort_unless(ExamAccess::teaches($classroomId), 403, 'این کلاس به شما تخصیص داده نشده است.');

        return response()->json(['data' => Student::inClassroom($classroomId)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Exam::query()->with(self::WITH)->withCount([
            'questions as questions_count' => fn ($q) => $q->reorder(),
            'attempts as attempts_count' => fn ($q) => $q->whereIn('status', ['submitted', 'graded']),
        ]);

        if (! ExamAccess::isManager()) {
            $query->where('staff_id', ExamAccess::staffId() ?? 0);
        }
        foreach (['classroom_id', 'subject_id', 'mode'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        if ($request->filled('q')) {
            $query->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%');
        }
        match ($request->query('when')) {
            'upcoming' => $query->where('starts_at', '>', now()),
            'open' => $query->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now())),
            'past' => $query->where('ends_at', '<', now()),
            'draft' => $query->where('is_published', false),
            default => null,
        };

        $page = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $page->getCollection()->each(fn (Exam $e) => $e->setAttribute('target_count', $e->targetedStudents()->count()));

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $exam = $this->find($id)->load(self::WITH);

        return response()->json([
            'exam' => $exam,
            'student_ids' => $exam->target === 'students' ? $exam->students()->pluck('students.id') : [],
            'questions' => $exam->questions()->get(),
            'locked' => $exam->attempts()->exists(),
            'target_count' => $exam->targetedStudents()->count(),
            'participants' => $exam->attempts()->whereIn('status', ['submitted', 'graded'])->distinct()->count('student_id'),
            'pending_manual' => (int) $exam->attempts()->where('status', 'submitted')->sum('pending_manual'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $this->validated($request, true);

        $classroom = Classroom::findOrFail($d['classroom_id']);
        if (! ExamAccess::teaches($classroom->id, (int) $d['subject_id'])) {
            throw ValidationException::withMessages(['classroom_id' => ['این کلاس و درس به شما تخصیص داده نشده است.']]);
        }
        $staffId = ExamAccess::isManager() ? ($d['staff_id'] ?? ExamAccess::staffId()) : ExamAccess::requireStaffId();
        if (! $staffId) {
            throw ValidationException::withMessages(['staff_id' => ['معلم آزمون را انتخاب کنید.']]);
        }

        $studentIds = array_values(array_unique($d['student_ids'] ?? []));
        $this->checkStudents($d['target'], $studentIds, $classroom->id);

        $exam = DB::transaction(function () use ($d, $classroom, $staffId, $studentIds) {
            $exam = new Exam($this->fields($d));
            $exam->academic_year_id = $classroom->academic_year_id;
            $exam->classroom_id = $classroom->id;
            $exam->subject_id = $d['subject_id'];
            $exam->staff_id = $staffId;
            $exam->starts_at = $this->at($d, 'starts');
            $exam->ends_at = $this->at($d, 'ends');
            $exam->save();

            if ($d['target'] === 'students') {
                $exam->students()->sync($studentIds);
            }
            foreach (array_values($d['question_ids'] ?? []) as $i => $qid) {
                $q = Question::find($qid);
                if ($q) {
                    $this->snapshot($exam, $q, $i, null);
                }
            }
            $this->refreshTotal($exam);

            return $exam;
        });

        return response()->json($exam->load(self::WITH), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);
        $d = $this->validated($request, false);
        $locked = $exam->attempts()->exists();

        // پس از شروع اولین شرکت‌کننده فقط موارد بی‌خطر قابل تغییر است
        $allowed = $locked
            ? ['title', 'description', 'show_result', 'show_answers']
            : ['title', 'description', 'mode', 'duration_minutes', 'shuffle_questions', 'shuffle_options', 'negative_ratio', 'show_result', 'show_answers', 'max_attempts', 'track_activity'];
        $exam->fill(array_intersect_key($this->fields($d), array_flip($allowed)));

        if (! $locked || $request->hasAny(['ends_date'])) {
            $exam->ends_at = $this->at($d, 'ends');
        }
        if (! $locked) {
            $exam->starts_at = $this->at($d, 'starts');
        }
        $exam->save();

        return response()->json($exam->load(self::WITH));
    }

    public function destroy(int $id): JsonResponse
    {
        $exam = $this->find($id);

        DB::transaction(function () use ($exam) {
            foreach ($exam->questions()->get() as $q) {
                if ($q->media_path) {
                    Storage::disk('local')->delete($q->media_path);
                }
            }
            $exam->delete();
        });

        return response()->json(null, 204);
    }

    /** استفاده مجدد: کپی آزمون (با سؤال‌ها) برای زمان جدید */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        $src = $this->find($id);
        $d = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'starts_date' => ['nullable', 'date'], 'starts_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'ends_date' => ['nullable', 'date'], 'ends_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ]);

        $copy = DB::transaction(function () use ($src, $d) {
            $copy = $src->replicate(['is_published', 'total_points', 'starts_at', 'ends_at']);
            $copy->title = $d['title'] ?? ($src->title.' (کپی)');
            $copy->is_published = false;
            $copy->starts_at = $this->at($d, 'starts');
            $copy->ends_at = $this->at($d, 'ends');
            $copy->save();

            if ($src->target === 'students') {
                $copy->students()->sync($src->students()->pluck('students.id')->all());
            }
            foreach ($src->questions()->get() as $i => $q) {
                $new = $q->replicate(['exam_id']);
                $new->exam_id = $copy->id;
                $new->sort_order = $i;
                $new->media_path = $this->copyMedia($q->media_path);
                $new->save();
            }
            $this->refreshTotal($copy);

            return $copy;
        });

        return response()->json($copy->load(self::WITH), 201);
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);
        $publish = $request->boolean('published', true);

        if ($publish) {
            if (! $exam->questions()->exists()) {
                throw ValidationException::withMessages(['published' => ['برای انتشار، دست‌کم یک سؤال به آزمون اضافه کنید.']]);
            }
            if ($exam->mode === 'timed' && ! $exam->starts_at) {
                throw ValidationException::withMessages(['published' => ['برای آزمون زمان‌دار، زمان شروع را مشخص کنید.']]);
            }
        } elseif ($exam->attempts()->exists()) {
            throw ValidationException::withMessages(['published' => ['آزمونی که شرکت‌کننده دارد را نمی‌توان از انتشار خارج کرد.']]);
        }

        $exam->forceFill(['is_published' => $publish])->save();

        return response()->json(['is_published' => $publish]);
    }

    // ---------- سؤال‌های آزمون ----------

    public function addQuestions(Request $request, int $id): JsonResponse
    {
        $exam = $this->editable($id);
        $d = $request->validate([
            'question_ids' => ['required', 'array', 'min:1', 'max:100'],
            'question_ids.*' => ['integer'],
            'points' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
        ]);

        $have = $exam->questions()->pluck('question_id')->filter()->all();
        $order = (int) $exam->questions()->max('sort_order') + 1;
        $added = 0;

        DB::transaction(function () use ($d, $exam, $have, &$order, &$added) {
            foreach (Question::whereIn('id', array_unique($d['question_ids']))->get() as $q) {
                if (in_array($q->id, $have, true)) {
                    continue;
                }
                $this->snapshot($exam, $q, $order++, $d['points'] ?? null);
                $added++;
            }
            $this->refreshTotal($exam);
        });

        return response()->json(['added' => $added, 'total_points' => $exam->total_points]);
    }

    /** ساخت تصادفی: انتخاب چند سؤال از بانک بر اساس فیلترها */
    public function randomQuestions(Request $request, int $id): JsonResponse
    {
        $exam = $this->editable($id);
        $d = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:100'],
            'subject_id' => ['nullable', 'integer'],
            'grade_id' => ['nullable', 'integer'],
            'chapter' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'types' => ['nullable', 'array'],
            'types.*' => ['string'],
            'points' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
        ]);

        $have = $exam->questions()->pluck('question_id')->filter()->all();
        $pool = Question::query()
            ->where('subject_id', $d['subject_id'] ?? $exam->subject_id)
            ->when($have, fn ($q) => $q->whereNotIn('id', $have))
            ->when(! empty($d['grade_id']), fn ($q) => $q->where('grade_id', $d['grade_id']))
            ->when(! empty($d['chapter']), fn ($q) => $q->where('chapter', $d['chapter']))
            ->when(! empty($d['topic']), fn ($q) => $q->where('topic', $d['topic']))
            ->when(! empty($d['difficulty']), fn ($q) => $q->where('difficulty', $d['difficulty']))
            ->when(! empty($d['types']), fn ($q) => $q->whereIn('type', $d['types']))
            ->inRandomOrder()->limit($d['count'])->get();

        $order = (int) $exam->questions()->max('sort_order') + 1;
        DB::transaction(function () use ($pool, $exam, $d, &$order) {
            foreach ($pool as $q) {
                $this->snapshot($exam, $q, $order++, $d['points'] ?? null);
            }
            $this->refreshTotal($exam);
        });

        return response()->json(['requested' => $d['count'], 'added' => $pool->count(), 'total_points' => $exam->total_points]);
    }

    /** تغییر بارم و ترتیب سؤال‌ها */
    public function updateQuestions(Request $request, int $id): JsonResponse
    {
        $exam = $this->editable($id);
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['required', 'integer'],
            'items.*.points' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        DB::transaction(function () use ($d, $exam) {
            $mine = $exam->questions()->get()->keyBy('id');
            foreach ($d['items'] as $item) {
                $q = $mine->get($item['id']);
                if (! $q) {
                    continue;
                }
                if (isset($item['points'])) {
                    $q->points = $item['points'];
                }
                if (isset($item['sort_order'])) {
                    $q->sort_order = $item['sort_order'];
                }
                $q->save();
            }
            $this->refreshTotal($exam);
        });

        return response()->json(['total_points' => $exam->total_points]);
    }

    public function removeQuestion(int $id, int $questionId): JsonResponse
    {
        $exam = $this->editable($id);
        $q = $exam->questions()->where('id', $questionId)->firstOrFail();

        if ($q->media_path) {
            Storage::disk('local')->delete($q->media_path);
        }
        $q->delete();
        $this->refreshTotal($exam);

        return response()->json(['total_points' => $exam->total_points]);
    }

    // ---------- شرکت‌کنندگان و تصحیح ----------

    public function attempts(int $id): JsonResponse
    {
        $exam = $this->find($id);
        $students = $exam->targetedStudents()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);
        $all = ExamAttempt::where('exam_id', $exam->id)->orderBy('attempt_no')->get()->groupBy('student_id');

        return response()->json([
            'total_points' => $exam->total_points,
            'rows' => $students->map(function ($s) use ($all) {
                $list = $all->get($s->id, collect());
                $done = $list->whereIn('status', ['submitted', 'graded']);

                return [
                    'student' => $s,
                    'best_score' => $done->max('score'),
                    'attempts' => $list->map(fn (ExamAttempt $a) => [
                        'id' => $a->id,
                        'attempt_no' => $a->attempt_no,
                        'status' => $a->status,
                        'score' => $a->score,
                        'pending_manual' => $a->pending_manual,
                        'submitted_at' => $a->submitted_at?->toIso8601String(),
                        'auto_submitted' => $a->auto_submitted,
                        'result_released' => $a->result_released,
                        'activity' => $a->activity['counts'] ?? (object) [],
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    public function attempt(int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::with('student:id,first_name,last_name,student_code,photo_path')->findOrFail($attemptId);
        $exam = Exam::findOrFail($attempt->exam_id);
        abort_unless(ExamAccess::canManage($exam), 403);
        abort_if($attempt->status === 'in_progress', 422, 'این آزمون هنوز در حال انجام است.');

        $answers = ExamAnswer::where('attempt_id', $attempt->id)->get()->keyBy('exam_question_id');

        return response()->json([
            'attempt' => $attempt->makeHidden(['layout', 'answers']),
            'exam' => $exam->only(['id', 'title', 'total_points', 'show_result']),
            'items' => $exam->questions()->get()->map(fn (ExamQuestion $q) => [
                'question' => $q,
                'answer' => $answers->get($q->id),
            ])->values(),
        ]);
    }

    /** نمره‌دهی دستی (تشریحی‌ها یا اصلاح نمره هر سؤال) */
    public function gradeAttempt(Request $request, int $attemptId): JsonResponse
    {
        $attempt = ExamAttempt::findOrFail($attemptId);
        $exam = Exam::findOrFail($attempt->exam_id);
        abort_unless(ExamAccess::canManage($exam), 403);
        abort_if($attempt->status === 'in_progress', 422, 'این آزمون هنوز در حال انجام است.');

        $d = $request->validate([
            'grades' => ['nullable', 'array', 'max:200'],
            'grades.*.answer_id' => ['required', 'integer'],
            'grades.*.score' => ['required', 'numeric'],
            'grades.*.feedback' => ['nullable', 'string', 'max:3000'],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'release' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($d, $attempt, $exam) {
            $items = ExamAnswer::where('attempt_id', $attempt->id)->with('examQuestion')->get()->keyBy('id');

            foreach ($d['grades'] ?? [] as $g) {
                $a = $items->get($g['answer_id']);
                if (! $a) {
                    throw ValidationException::withMessages(['grades' => ['پاسخ نامعتبر است.']]);
                }
                $max = (float) $a->examQuestion->points;
                $min = $a->examQuestion->type === 'essay' ? 0 : -$max;
                if ($g['score'] > $max + 1e-9 || $g['score'] < $min - 1e-9) {
                    throw ValidationException::withMessages(['grades' => ["نمره هر سؤال باید بین {$min} و {$max} باشد."]]);
                }
                $a->forceFill([
                    'score' => round((float) $g['score'], 2),
                    'is_correct' => (float) $g['score'] >= $max - 1e-9,
                    'feedback' => $g['feedback'] ?? $a->feedback,
                ])->save();
            }

            if (array_key_exists('feedback', $d)) {
                $attempt->feedback = $d['feedback'];
            }
            $attempt->graded_by = Auth::id();
            $attempt->save();

            ExamEngine::recompute($attempt);

            if (isset($d['release'])) {
                abort_if($d['release'] && $attempt->pending_manual > 0, 422, 'ابتدا همه سؤال‌های تشریحی را تصحیح کنید.');
                $attempt->forceFill(['result_released' => (bool) $d['release']])->save();
            }
        });

        return response()->json($attempt->fresh()->makeHidden(['layout', 'answers']));
    }

    /** انتشار (یا پنهان‌سازی) نتیجه برای همه شرکت‌کنندگان تصحیح‌شده */
    public function release(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);
        $release = $request->boolean('release', true);

        $query = ExamAttempt::where('exam_id', $exam->id)->whereIn('status', ['submitted', 'graded']);
        if ($release) {
            $query->where('pending_manual', 0);
        }
        $count = $query->update(['result_released' => $release]);

        return response()->json(['updated' => $count]);
    }

    /** تحلیل دشواری سؤال‌ها، تمایز و کیفیت آزمون + گزارش درست/غلط/بی‌پاسخ هر سؤال */
    public function analysis(int $id): JsonResponse
    {
        $exam = $this->find($id);
        $questions = $exam->questions()->get();

        // بهترین تلاش هر دانش‌آموز (فقط تلاش‌های کاملاً تصحیح‌شده)
        $attempts = ExamAttempt::where('exam_id', $exam->id)->where('status', 'graded')->get()
            ->groupBy('student_id')->map(fn ($g) => $g->sortByDesc('score')->first())->values();

        $n = $attempts->count();
        $total = (float) $exam->total_points ?: 1.0;
        $scores = $attempts->pluck('score')->map(fn ($s) => (float) $s)->values();

        $stats = [
            'participants' => $n, 'total_points' => $exam->total_points,
            'mean' => null, 'median' => null, 'sd' => null, 'min' => null, 'max' => null,
            'pass_rate' => null, 'reliability' => null, 'quality' => null, 'distribution' => array_fill(0, 10, 0),
        ];

        if ($n === 0) {
            return response()->json(['stats' => $stats, 'questions' => []]);
        }

        $mean = $scores->avg();
        $sorted = $scores->sort()->values();
        $median = $n % 2 ? $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;
        $sd = sqrt($scores->map(fn ($s) => ($s - $mean) ** 2)->sum() / max(1, $n - 1));

        foreach ($scores as $s) {
            $stats['distribution'][min(9, max(0, (int) floor($s / $total * 10)))]++;
        }
        $stats = array_merge($stats, [
            'mean' => round($mean, 2), 'median' => round($median, 2), 'sd' => round($sd, 2),
            'min' => $scores->min(), 'max' => $scores->max(),
            'pass_rate' => round($scores->filter(fn ($s) => $s >= $total / 2)->count() / $n * 100, 1),
        ]);

        $byAttempt = ExamAnswer::whereIn('attempt_id', $attempts->pluck('id'))->get()->groupBy('exam_question_id');
        $rank = $attempts->sortByDesc('score')->pluck('id')->values()->all(); // نمرات از زیاد به کم
        $k = $n >= 6 ? max(1, (int) round($n * 0.27)) : 0;
        $upper = $k ? array_slice($rank, 0, $k) : [];
        $lower = $k ? array_slice($rank, -$k) : [];

        $itemScores = []; // برای آلفای کرونباخ
        $rows = [];
        foreach ($questions as $q) {
            $list = ($byAttempt->get($q->id) ?? collect())->keyBy('attempt_id');
            $points = (float) $q->points ?: 1.0;
            $ratio = fn ($a) => $a ? min(1.0, max(0.0, (float) $a->score / $points)) : 0.0;

            $itemScores[$q->id] = $attempts->map(fn ($at) => (float) ($list->get($at->id)?->score ?? 0))->all();

            $correct = $list->where('is_correct', true)->count();
            $blank = $list->where('is_blank', true)->count();
            $p = $attempts->avg(fn ($at) => $ratio($list->get($at->id)));
            $d = $k ? (collect($upper)->avg(fn ($aid) => $ratio($list->get($aid))) - collect($lower)->avg(fn ($aid) => $ratio($list->get($aid)))) : null;

            $flags = [];
            if ($p > 0.9) {
                $flags[] = 'too_easy';
            }
            if ($p < 0.2) {
                $flags[] = 'too_hard';
            }
            if ($d !== null && $d < 0.2) {
                $flags[] = $d < 0 ? 'negative_discrimination' : 'weak_discrimination';
            }

            $row = [
                'id' => $q->id, 'type' => $q->type, 'text' => $q->text, 'points' => $q->points,
                'answered' => $n - $blank, 'correct' => $correct, 'blank' => $blank,
                'wrong' => max(0, $n - $correct - $blank),
                'difficulty_index' => round($p, 2),
                'difficulty_label' => $p >= 0.8 ? 'easy' : ($p >= 0.4 ? 'medium' : 'hard'),
                'discrimination' => $d === null ? null : round($d, 2),
                'flags' => $flags,
            ];
            if ($q->type === 'mcq') {
                $dist = array_fill(0, count($q->data['options']), 0);
                foreach ($list as $a) {
                    if (is_int($a->response) && isset($dist[$a->response])) {
                        $dist[$a->response]++;
                    }
                }
                $row['options'] = array_map(fn ($i, $t) => ['text' => $t, 'count' => $dist[$i], 'correct' => $i === $q->data['correct']], array_keys($q->data['options']), $q->data['options']);
            }
            $rows[] = $row;
        }

        // آلفای کرونباخ: پایایی (همسانی درونی) آزمون
        $kItems = count($itemScores);
        if ($kItems > 1 && $n > 2) {
            $var = fn (array $v) => array_sum(array_map(fn ($x) => ($x - array_sum($v) / count($v)) ** 2, $v)) / (count($v) - 1);
            $sumVar = array_sum(array_map($var, $itemScores));
            $totalVar = $var($scores->all());
            if ($totalVar > 0) {
                $alpha = $kItems / ($kItems - 1) * (1 - $sumVar / $totalVar);
                $stats['reliability'] = round($alpha, 2);
            }
        }
        $stats['quality'] = match (true) {
            $n < 5 || $stats['reliability'] === null => 'insufficient',
            $stats['reliability'] >= 0.8 => 'excellent',
            $stats['reliability'] >= 0.7 => 'good',
            $stats['reliability'] >= 0.6 => 'acceptable',
            default => 'weak',
        };

        return response()->json(['stats' => $stats, 'questions' => $rows]);
    }

    // ---------- ابزارها ----------

    private function find(int $id): Exam
    {
        $exam = Exam::findOrFail($id);
        abort_unless(ExamAccess::canManage($exam), 403, 'دسترسی به این آزمون مجاز نیست.');

        return $exam;
    }

    /** آزمونی که هنوز کسی شروع نکرده و سؤال‌هایش قابل تغییر است */
    private function editable(int $id): Exam
    {
        $exam = $this->find($id);
        abort_if($exam->attempts()->exists(), 422, 'پس از شروع اولین شرکت‌کننده، سؤال‌های آزمون قابل تغییر نیست.');

        return $exam;
    }

    private function refreshTotal(Exam $exam): void
    {
        $exam->forceFill(['total_points' => (float) $exam->questions()->sum('points')])->save();
    }

    /** نسخه‌برداری از سؤال بانک داخل آزمون (همراه با کپی فایل پیوست) */
    private function snapshot(Exam $exam, Question $q, int $order, $points): ExamQuestion
    {
        $eq = new ExamQuestion([
            'sort_order' => $order, 'type' => $q->type, 'text' => $q->text, 'data' => $q->data,
            'explanation' => $q->explanation, 'points' => $points ?? $q->default_points,
        ]);
        $eq->exam_id = $exam->id;
        $eq->question_id = $q->id;
        $eq->media_path = $this->copyMedia($q->media_path);
        $eq->media_mime = $q->media_path ? $q->media_mime : null;
        $eq->media_name = $q->media_path ? $q->media_name : null;
        $eq->save();

        return $eq;
    }

    private function copyMedia(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $new = 'exams/'.SchoolContext::id().'/exam-media/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
        Storage::disk('local')->copy($path, $new);

        return $new;
    }

    private function at(array $d, string $key): ?Carbon
    {
        if (empty($d[$key.'_date'])) {
            return null;
        }

        return Carbon::parse($d[$key.'_date'].' '.($d[$key.'_time'] ?? ($key === 'ends' ? '23:59' : '00:00')));
    }

    private function checkStudents(string $target, array $ids, int $classroomId): void
    {
        if ($target !== 'students') {
            return;
        }
        if (! $ids) {
            throw ValidationException::withMessages(['student_ids' => ['دست‌کم یک دانش‌آموز را انتخاب کنید.']]);
        }
        if (Student::whereIn('id', $ids)->inClassroom($classroomId)->count() !== count($ids)) {
            throw ValidationException::withMessages(['student_ids' => ['فهرست شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
        }
    }

    /** مقادیر پیش‌فرض و قواعد هر حالت آزمون */
    private function fields(array $d): array
    {
        $f = array_intersect_key($d, array_flip([
            'title', 'description', 'mode', 'duration_minutes', 'shuffle_questions', 'shuffle_options',
            'negative_ratio', 'show_result', 'show_answers', 'max_attempts', 'track_activity', 'target',
        ]));

        // مقدار null فقط برای فیلدهای اختیاری معنی دارد؛ بقیه به پیش‌فرض برمی‌گردند
        $nullable = ['description', 'duration_minutes', 'max_attempts'];
        $f = array_filter($f, fn ($v, $k) => $v !== null || in_array($k, $nullable, true), ARRAY_FILTER_USE_BOTH);

        $f += [
            'mode' => 'timed', 'shuffle_questions' => false, 'shuffle_options' => false, 'negative_ratio' => 0,
            'show_result' => 'immediate', 'show_answers' => false, 'track_activity' => true, 'target' => 'class',
        ];

        if (($f['mode'] ?? 'timed') === 'practice') {
            $f['show_result'] = 'immediate'; // آزمون تمرینی همیشه فوراً نتیجه می‌دهد
            $f['max_attempts'] = $d['max_attempts'] ?? null;
        } else {
            $f['max_attempts'] = $d['max_attempts'] ?? 1;
        }

        return $f;
    }

    private function validated(Request $request, bool $creating): array
    {
        $school = SchoolContext::id();
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'mode' => ['required', Rule::in(['timed', 'practice'])],
            'starts_date' => ['required_if:mode,timed', 'nullable', 'date'],
            'starts_time' => $time,
            'ends_date' => ['required_if:mode,timed', 'nullable', 'date', 'after_or_equal:starts_date'],
            'ends_time' => $time,
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
            'negative_ratio' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'show_result' => ['nullable', Rule::in(['immediate', 'after_review'])],
            'show_answers' => ['boolean'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:20'],
            'track_activity' => ['boolean'],
        ];

        if ($creating) {
            $rules += [
                'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
                'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
                'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
                'target' => ['required', Rule::in(['class', 'students'])],
                'student_ids' => ['nullable', 'array', 'max:200'],
                'student_ids.*' => ['integer'],
                'question_ids' => ['nullable', 'array', 'max:100'],
                'question_ids.*' => ['integer'],
            ];
        }

        $d = $request->validate($rules);

        if ($d['mode'] === 'timed') {
            $starts = $this->at($d, 'starts');
            $ends = $this->at($d, 'ends');
            if ($starts && $ends && $ends->lte($starts)) {
                throw ValidationException::withMessages(['ends_date' => ['پایان آزمون باید بعد از شروع آن باشد.']]);
            }
        }

        return $d;
    }
}
