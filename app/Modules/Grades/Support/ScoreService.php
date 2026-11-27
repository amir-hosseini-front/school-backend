<?php

namespace App\Modules\Grades\Support;

use App\Modules\Grades\Models\Exam;
use App\Modules\Grades\Models\ExamScore;
use App\Modules\Grades\Models\ScoreChange;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** ثبت و اصلاح نمره؛ اصلاح بعد از تأیید فقط با دلیل است و در score_changes ثبت می‌شود. */
final class ScoreService
{
    /**
     * @param array<int, array{student_id:int, score?:mixed, level_id?:mixed, status?:string, makeup_status?:string, note?:string}> $rows
     * @return int تعداد ردیف‌های ذخیره‌شده
     */
    public static function save(Exam $exam, array $rows, ?string $reason = null): int
    {
        $approved = $exam->status === 'approved';
        if ($approved && ! $reason) {
            throw ValidationException::withMessages(['reason' => ['برای اصلاح نمره بعد از تأیید، دلیل را بنویسید.']]);
        }

        $scheme = GradeCalculator::scheme(GradeCalculator::stageIdOfClassroom($exam->classroom_id));
        $levels = collect($scheme['levels'])->keyBy('id');
        $saved = 0;

        DB::transaction(function () use ($exam, $rows, $reason, $approved, $scheme, $levels, &$saved) {
            foreach ($rows as $row) {
                $status = $row['status'] ?? 'scored';
                $score = null;
                $levelId = null;

                if ($status === 'scored') {
                    if ($scheme['type'] !== 'numeric') {
                        $level = $levels->get((int) ($row['level_id'] ?? 0));
                        if ($level) {
                            $score = (float) $level['value'];
                            $levelId = $level['id'];
                        }
                    } elseif (isset($row['score']) && $row['score'] !== '') {
                        $score = (float) $row['score'];
                    }

                    if ($score !== null && ($score < 0 || $score > $exam->max_score + 1e-9)) {
                        throw ValidationException::withMessages(['rows' => ["نمره باید بین ۰ و {$exam->max_score} باشد."]]);
                    }
                }

                $existing = ExamScore::where('exam_id', $exam->id)->where('student_id', $row['student_id'])->first();
                $makeup = $row['makeup_status'] ?? ($existing->makeup_status ?? 'none');

                if ($status === 'scored') {
                    // نمره‌ای که پس از غیبت ثبت می‌شود، همان آزمون جبرانی است
                    $makeup = ($existing && str_starts_with((string) $existing->status, 'absent')) ? 'done' : ($makeup === 'pending' ? 'none' : $makeup);
                } elseif (str_starts_with($status, 'absent') && $makeup === 'none') {
                    $makeup = $status === 'absent_excused' ? 'pending' : 'none';
                }

                $changed = ! $existing
                    || $existing->score !== $score
                    || $existing->status !== $status;

                if ($approved && $existing && $changed) {
                    ScoreChange::create([
                        'exam_id' => $exam->id,
                        'student_id' => $row['student_id'],
                        'old_score' => $existing->score,
                        'new_score' => $score,
                        'old_status' => $existing->status,
                        'new_status' => $status,
                        'reason' => $reason,
                        'changed_by' => Auth::id(),
                        'created_at' => now(),
                    ]);
                }

                $record = $existing ?? new ExamScore(['exam_id' => $exam->id, 'student_id' => $row['student_id']]);
                $record->forceFill([
                    'score' => $score,
                    'level_id' => $levelId,
                    'status' => $status,
                    'makeup_status' => $makeup,
                    'note' => $row['note'] ?? null,
                    'updated_by' => Auth::id(),
                ])->save();
                $saved++;
            }
        });

        return $saved;
    }
}
