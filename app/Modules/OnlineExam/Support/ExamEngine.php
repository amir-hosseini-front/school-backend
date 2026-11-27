<?php

namespace App\Modules\OnlineExam\Support;

use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamAnswer;
use App\Modules\OnlineExam\Models\ExamAttempt;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** منطق برگزاری آزمون: زمان‌بندی، شروع، پایان و تصحیح خودکار */
final class ExamEngine
{
    /** مهلت اضافه (ثانیه) برای تأخیر شبکه هنگام ارسال پاسخ در آخرین لحظه */
    public const GRACE_SECONDS = 20;

    public static function deadlineFor(Exam $exam, Carbon $startedAt): ?Carbon
    {
        $byDuration = $exam->duration_minutes ? $startedAt->copy()->addMinutes($exam->duration_minutes) : null;
        $byWindow = $exam->ends_at?->copy();

        if ($byDuration && $byWindow) {
            return $byDuration->lt($byWindow) ? $byDuration : $byWindow;
        }

        return $byDuration ?? $byWindow;
    }

    /** وضعیت پنجره آزمون: upcoming | open | closed */
    public static function window(Exam $exam): string
    {
        if ($exam->starts_at && now()->lt($exam->starts_at)) {
            return 'upcoming';
        }
        if ($exam->ends_at && now()->gt($exam->ends_at)) {
            return 'closed';
        }

        return 'open';
    }

    /** @return array{ok:bool, reason:?string} */
    public static function canStart(Exam $exam, int $studentId): array
    {
        if (! $exam->is_published) {
            return ['ok' => false, 'reason' => 'این آزمون هنوز منتشر نشده است.'];
        }
        $w = self::window($exam);
        if ($w === 'upcoming') {
            return ['ok' => false, 'reason' => 'زمان شروع آزمون فرا نرسیده است.'];
        }
        if ($w === 'closed') {
            return ['ok' => false, 'reason' => 'زمان آزمون به پایان رسیده است.'];
        }
        if ($exam->max_attempts !== null) {
            $used = ExamAttempt::where('exam_id', $exam->id)->where('student_id', $studentId)->count();
            if ($used >= $exam->max_attempts) {
                return ['ok' => false, 'reason' => 'تعداد دفعات مجاز شرکت در این آزمون تمام شده است.'];
            }
        }
        if (! $exam->questions()->exists()) {
            return ['ok' => false, 'reason' => 'این آزمون هنوز سؤالی ندارد.'];
        }

        return ['ok' => true, 'reason' => null];
    }

    /** ترتیب تصادفی سؤال‌ها و گزینه‌ها برای یک شرکت‌کننده */
    public static function buildLayout(Exam $exam): array
    {
        $questions = $exam->questions()->get();
        $ids = $questions->pluck('id')->all();
        if ($exam->shuffle_questions) {
            shuffle($ids);
        }

        $options = [];
        foreach ($questions as $q) {
            $o = QuestionTypes::layoutFor($q, (bool) $exam->shuffle_options);
            if ($o !== null) {
                $options[$q->id] = $o;
            }
        }

        return ['order' => $ids, 'options' => $options];
    }

    /** پایان‌دادن به آزمونی که مهلتش گذشته (در صورت لزوم) */
    public static function finalizeIfExpired(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->status === 'in_progress' && $attempt->deadline_at && now()->gt($attempt->deadline_at->copy()->addSeconds(self::GRACE_SECONDS))) {
            return self::finalize($attempt, true);
        }

        return $attempt;
    }

    /** ثبت نهایی و تصحیح خودکار. تصحیح تشریحی‌ها پس از آن توسط معلم انجام می‌شود. */
    public static function finalize(ExamAttempt $attempt, bool $auto = false): ExamAttempt
    {
        return DB::transaction(function () use ($attempt, $auto) {
            // قفل ردیف تا دو درخواست همزمان (ارسال دستی و پایان زمان) دوبار تصحیح نکنند
            $attempt = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if ($attempt->status !== 'in_progress') {
                return $attempt;
            }

            $exam = Exam::withoutGlobalScopes()->findOrFail($attempt->exam_id);
            $draft = $attempt->answers ?? [];
            $pending = 0;
            $score = 0.0;

            foreach ($exam->questions()->get() as $q) {
                $response = QuestionTypes::cleanResponse($q, $draft[$q->id] ?? null);
                $g = QuestionTypes::grade($q, $response, (float) $exam->negative_ratio);

                ExamAnswer::create([
                    'attempt_id' => $attempt->id,
                    'exam_question_id' => $q->id,
                    'question_id' => $q->question_id,
                    'response' => $response,
                    'is_blank' => $g['blank'],
                    'is_correct' => $g['correct'],
                    'score' => $g['score'],
                    'needs_manual' => $g['manual'],
                ]);

                $pending += $g['manual'] ? 1 : 0;
                $score += (float) ($g['score'] ?? 0);
            }

            $attempt->forceFill([
                'status' => $pending ? 'submitted' : 'graded',
                'submitted_at' => now(),
                'auto_submitted' => $auto,
                'score' => max(0, round($score, 2)),
                'total_points' => $exam->total_points,
                'pending_manual' => $pending,
                'answers' => $draft,
            ]);
            $attempt->result_released = self::shouldRelease($exam, $pending);
            $attempt->save();

            return $attempt;
        });
    }

    /** پس از تصحیح دستی: جمع نمره را دوباره حساب می‌کند */
    public static function recompute(ExamAttempt $attempt): ExamAttempt
    {
        $exam = Exam::withoutGlobalScopes()->findOrFail($attempt->exam_id);
        $items = ExamAnswer::where('attempt_id', $attempt->id)->get();

        $pending = $items->where('needs_manual', true)->whereNull('score')->count();
        $attempt->forceFill([
            'score' => max(0, round((float) $items->sum('score'), 2)),
            'pending_manual' => $pending,
            'status' => $pending ? 'submitted' : 'graded',
        ]);
        if (! $pending && $exam->show_result === 'immediate') {
            $attempt->result_released = true;
        }
        $attempt->save();

        return $attempt;
    }

    /** نتیجه بلافاصله نمایش داده شود؟ (فقط اگر تصحیح دستی‌ای باقی نمانده) */
    public static function shouldRelease(Exam $exam, int $pending): bool
    {
        return $pending === 0 && ($exam->mode === 'practice' || $exam->show_result === 'immediate');
    }

    /** شمارنده‌های رویدادهای مشکوک را به‌روز می‌کند */
    public static function logActivity(ExamAttempt $attempt, array $events): void
    {
        $allowed = ['blur', 'hidden', 'fullscreen_exit', 'copy', 'paste', 'contextmenu'];
        $log = $attempt->activity ?? ['counts' => [], 'last_at' => null];
        $changed = false;

        foreach (array_slice($events, 0, 50) as $e) {
            $type = is_array($e) ? ($e['type'] ?? null) : $e;
            if (is_string($type) && in_array($type, $allowed, true)) {
                $log['counts'][$type] = min(9999, ($log['counts'][$type] ?? 0) + 1);
                $log['last_at'] = now()->toIso8601String();
                $changed = true;
            }
        }

        if ($changed) {
            $attempt->activity = $log;
        }
    }
}
