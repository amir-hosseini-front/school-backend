<?php

namespace App\Modules\OnlineExam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamAnswer;
use App\Modules\OnlineExam\Models\ExamAttempt;
use App\Modules\OnlineExam\Support\ExamAccess;
use App\Modules\OnlineExam\Support\ExamEngine;
use App\Modules\OnlineExam\Support\QuestionTypes;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** پنل دانش‌آموز: فهرست آزمون‌ها، شروع، ذخیره خودکار، ثبت نهایی و مشاهده نتیجه */
class StudentExamController extends Controller
{
    public function index(): JsonResponse
    {
        $student = ExamAccess::requireStudent();

        $exams = $this->visible($student)->with(['subject:id,name', 'staff:id,first_name,last_name'])
            ->withCount(['questions as questions_count' => fn ($q) => $q->reorder()])
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('starts_at')->orderByDesc('id')
            ->limit(200)->get();

        $attempts = ExamAttempt::where('student_id', $student->id)->whereIn('exam_id', $exams->pluck('id'))->get()->groupBy('exam_id');

        return response()->json(['data' => $exams->map(fn (Exam $e) => $this->listItem($e, $attempts->get($e->id, collect()), $student))->values()]);
    }

    public function show(int $id): JsonResponse
    {
        $student = ExamAccess::requireStudent();
        $exam = $this->targeted($id, $student)->load(['subject:id,name', 'staff:id,first_name,last_name']);
        $exam->loadCount(['questions as questions_count' => fn ($q) => $q->reorder()]);

        $attempts = ExamAttempt::where('exam_id', $exam->id)->where('student_id', $student->id)->orderBy('attempt_no')->get();
        $attempts = $attempts->map(fn ($a) => ExamEngine::finalizeIfExpired($a));

        return response()->json($this->listItem($exam, $attempts, $student) + [
            'description' => $exam->description,
            'negative_ratio' => $exam->negative_ratio,
            'shuffle_questions' => $exam->shuffle_questions,
            'track_activity' => $exam->track_activity,
            'show_result' => $exam->show_result,
            'attempts' => $attempts->map(fn (ExamAttempt $a) => $this->attemptSummary($a, $exam))->values(),
        ]);
    }

    /** شروع آزمون یا ادامه تلاش نیمه‌تمام */
    public function start(int $id): JsonResponse
    {
        $student = ExamAccess::requireStudent();
        $exam = $this->targeted($id, $student);

        $attempt = DB::transaction(function () use ($exam, $student) {
            $mine = ExamAttempt::where('exam_id', $exam->id)->where('student_id', $student->id)->lockForUpdate()->get();

            $running = $mine->firstWhere('status', 'in_progress');
            if ($running) {
                $running = ExamEngine::finalizeIfExpired($running);
                if ($running->status === 'in_progress') {
                    return $running;
                }
            }

            $can = ExamEngine::canStart($exam, $student->id);
            abort_unless($can['ok'], 422, $can['reason']);

            $now = now();
            $a = new ExamAttempt();
            $a->forceFill([
                'exam_id' => $exam->id,
                'student_id' => $student->id,
                'attempt_no' => (int) $mine->max('attempt_no') + 1,
                'status' => 'in_progress',
                'started_at' => $now,
                'deadline_at' => ExamEngine::deadlineFor($exam, $now),
                'layout' => ExamEngine::buildLayout($exam),
                'answers' => [],
            ])->save();

            return $a;
        });

        abort_unless($attempt->status === 'in_progress', 422, 'زمان این آزمون به پایان رسیده است.');

        return response()->json($this->runPayload($attempt, $exam));
    }

    /** ادامه آزمون (بعد از رفرش یا قطع اینترنت) */
    public function attempt(int $attemptId): JsonResponse
    {
        [$attempt, $exam] = $this->ownAttempt($attemptId);
        $attempt = ExamEngine::finalizeIfExpired($attempt);

        if ($attempt->status !== 'in_progress') {
            return response()->json(['finished' => true, 'attempt_id' => $attempt->id], 200);
        }

        return response()->json($this->runPayload($attempt, $exam));
    }

    /** ذخیره خودکار پاسخ‌ها + ثبت رویدادهای فعالیت */
    public function save(Request $request, int $attemptId): JsonResponse
    {
        [$attempt, $exam] = $this->ownAttempt($attemptId);
        $d = $request->validate(['answers' => ['nullable', 'array'], 'events' => ['nullable', 'array', 'max:50']]);

        $attempt = ExamEngine::finalizeIfExpired($attempt);
        if ($attempt->status !== 'in_progress') {
            return response()->json(['message' => 'زمان آزمون تمام شد و پاسخ‌های ذخیره‌شده شما ثبت نهایی شد.', 'code' => 'finished', 'attempt_id' => $attempt->id], 409);
        }

        $this->mergeAnswers($attempt, $exam, $d['answers'] ?? []);
        if ($exam->track_activity && ! empty($d['events'])) {
            ExamEngine::logActivity($attempt, $d['events']);
        }
        $attempt->save();

        return response()->json(['saved_at' => now()->toIso8601String(), 'deadline_at' => $attempt->deadline_at?->toIso8601String()]);
    }

    public function submit(Request $request, int $attemptId): JsonResponse
    {
        [$attempt, $exam] = $this->ownAttempt($attemptId);
        $d = $request->validate(['answers' => ['nullable', 'array'], 'events' => ['nullable', 'array', 'max:50']]);

        if ($attempt->status === 'in_progress') {
            // پاسخ‌های لحظه آخر فقط تا پایان مهلت (به‌علاوه چند ثانیه تحمل شبکه) پذیرفته می‌شوند
            $inTime = ! $attempt->deadline_at || now()->lte($attempt->deadline_at->copy()->addSeconds(ExamEngine::GRACE_SECONDS));
            if ($inTime) {
                $this->mergeAnswers($attempt, $exam, $d['answers'] ?? []);
                if ($exam->track_activity && ! empty($d['events'])) {
                    ExamEngine::logActivity($attempt, $d['events']);
                }
                $attempt->save();
            }
            ExamEngine::finalize($attempt, ! $inTime);
        }

        return response()->json($this->resultPayload(ExamAttempt::findOrFail($attemptId), $exam));
    }

    public function result(int $attemptId): JsonResponse
    {
        [$attempt, $exam] = $this->ownAttempt($attemptId);
        $attempt = ExamEngine::finalizeIfExpired($attempt);
        abort_if($attempt->status === 'in_progress', 422, 'آزمون هنوز در حال انجام است.');

        return response()->json($this->resultPayload($attempt, $exam));
    }

    // ---------- ابزارها ----------

    private function visible(Student $student)
    {
        return Exam::query()->where('is_published', true)->where(function ($w) use ($student) {
            $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $student->classroomIds()))
                ->orWhereIn('id', DB::table('online_exam_students')->where('student_id', $student->id)->select('exam_id'));
        });
    }

    private function targeted(int $id, Student $student): Exam
    {
        $exam = Exam::findOrFail($id);
        abort_unless($exam->is_published && ExamAccess::targetsStudent($exam, $student->id), 403, 'این آزمون برای شما تعریف نشده است.');

        return $exam;
    }

    /** @return array{0:ExamAttempt, 1:Exam} */
    private function ownAttempt(int $attemptId): array
    {
        $student = ExamAccess::requireStudent();
        $attempt = ExamAttempt::findOrFail($attemptId);
        abort_unless((int) $attempt->student_id === (int) $student->id, 403);

        return [$attempt, Exam::findOrFail($attempt->exam_id)];
    }

    /** پاسخ‌های ارسالی را پاک‌سازی و روی پیش‌نویس ادغام می‌کند */
    private function mergeAnswers(ExamAttempt $attempt, Exam $exam, array $incoming): void
    {
        $draft = $attempt->answers ?? [];
        foreach ($exam->questions()->get() as $q) {
            if (array_key_exists($q->id, $incoming) || array_key_exists((string) $q->id, $incoming)) {
                $draft[$q->id] = QuestionTypes::cleanResponse($q, $incoming[$q->id] ?? $incoming[(string) $q->id]);
            }
        }
        $attempt->answers = $draft;
    }

    private function listItem(Exam $e, $attempts, Student $student): array
    {
        $running = $attempts->first(fn ($a) => $a->status === 'in_progress'
            && (! $a->deadline_at || now()->lte($a->deadline_at->copy()->addSeconds(ExamEngine::GRACE_SECONDS))));
        $done = $attempts->whereIn('status', ['submitted', 'graded']);
        $released = $done->where('result_released', true);
        $can = ExamEngine::canStart($e, $student->id);
        // تلاش‌های منقضی‌شده‌ای که هنوز ثبت نهایی نشده‌اند هم یک بار مصرف‌شده حساب می‌شوند
        $used = $attempts->count();

        return [
            'id' => $e->id,
            'title' => $e->title,
            'subject' => $e->subject?->name,
            'teacher' => $e->staff?->full_name,
            'mode' => $e->mode,
            'starts_at' => $e->starts_at?->toIso8601String(),
            'ends_at' => $e->ends_at?->toIso8601String(),
            'duration_minutes' => $e->duration_minutes,
            'total_points' => $e->total_points,
            'questions_count' => $e->questions_count ?? null,
            'max_attempts' => $e->max_attempts,
            'window' => ExamEngine::window($e),
            'attempts_used' => $used,
            'running_attempt_id' => $running?->id,
            'can_start' => (bool) $running || $can['ok'],
            'reason' => $running ? null : $can['reason'],
            'best_score' => $released->max('score'),
            'has_pending_result' => $done->where('result_released', false)->isNotEmpty(),
            'server_now' => now()->toIso8601String(),
        ];
    }

    private function attemptSummary(ExamAttempt $a, Exam $exam): array
    {
        return [
            'id' => $a->id,
            'attempt_no' => $a->attempt_no,
            'status' => $a->status,
            'started_at' => $a->started_at?->toIso8601String(),
            'submitted_at' => $a->submitted_at?->toIso8601String(),
            'auto_submitted' => $a->auto_submitted,
            'result_released' => $a->result_released,
            'score' => $a->result_released ? $a->score : null,
            'total_points' => $exam->total_points,
        ];
    }

    /** سؤال‌های آزمون در حال انجام: بدون هیچ سرنخی از پاسخ صحیح */
    private function runPayload(ExamAttempt $attempt, Exam $exam): array
    {
        $byId = $exam->questions()->get()->keyBy('id');
        $layout = $attempt->layout ?? [];
        $order = array_values(array_filter($layout['order'] ?? $byId->keys()->all(), fn ($id) => $byId->has($id)));

        return [
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'description' => $exam->description,
                'mode' => $exam->mode,
                'duration_minutes' => $exam->duration_minutes,
                'total_points' => $exam->total_points,
                'negative_ratio' => $exam->negative_ratio,
                'track_activity' => $exam->track_activity,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'attempt_no' => $attempt->attempt_no,
                'started_at' => $attempt->started_at?->toIso8601String(),
                'deadline_at' => $attempt->deadline_at?->toIso8601String(),
                'server_now' => now()->toIso8601String(),
            ],
            'questions' => array_map(fn ($id) => QuestionTypes::publicView($byId[$id], $layout['options'][$id] ?? null), $order),
            'answers' => (object) ($attempt->answers ?? []),
        ];
    }

    private function resultPayload(ExamAttempt $attempt, Exam $exam): array
    {
        $base = [
            'attempt' => $this->attemptSummary($attempt, $exam),
            'exam' => ['id' => $exam->id, 'title' => $exam->title, 'mode' => $exam->mode, 'total_points' => $exam->total_points],
            'released' => $attempt->result_released,
            'pending_manual' => $attempt->pending_manual,
        ];

        if (! $attempt->result_released) {
            return $base + ['message' => $attempt->pending_manual
                ? 'پاسخ‌های شما ثبت شد. نتیجه پس از تصحیح سؤال‌های تشریحی توسط معلم اعلام می‌شود.'
                : 'پاسخ‌های شما ثبت شد. نتیجه پس از تأیید معلم اعلام می‌شود.'];
        }

        $answers = ExamAnswer::where('attempt_id', $attempt->id)->get()->keyBy('exam_question_id');
        $layout = $attempt->layout ?? [];

        return $base + [
            'score' => $attempt->score,
            'percent' => $exam->total_points > 0 ? round($attempt->score / $exam->total_points * 100, 1) : null,
            'feedback' => $attempt->feedback,
            'items' => $exam->questions()->get()->map(function ($q) use ($answers, $layout, $exam) {
                $a = $answers->get($q->id);
                $item = QuestionTypes::publicView($q, $layout['options'][$q->id] ?? null) + [
                    'response' => $a?->response,
                    'is_blank' => (bool) $a?->is_blank,
                    'is_correct' => $a?->is_correct,
                    'score' => $a?->score,
                    'feedback' => $a?->feedback,
                ];
                if ($exam->show_answers || $exam->mode === 'practice') {
                    $item['correct_answer'] = QuestionTypes::correctAnswer($q);
                    $item['explanation'] = $q->explanation;
                }

                return $item;
            })->values(),
        ];
    }
}
