<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Behavior\Models\BehaviorRecord;
use App\Modules\Homework\Models\Homework;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * تحلیل ریسک: ترکیب غیبت، نمرات، تکالیف و رویدادهای رفتاری برای شناسایی
 * دانش‌آموزان در معرض افت تحصیلی یا مشکلات رفتاری.
 */
class RiskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $days = (int) config('behavior.risk.window_days', 30);
        $from = Carbon::today()->subDays($days);
        $limit = min(max((int) $request->query('limit', 150), 1), 400);

        $students = Student::where('status', 'active')->orderBy('last_name')->limit($limit)->get();

        $rows = [];
        foreach ($students as $student) {
            $attendance = DailyAttendance::where('student_id', $student->id)
                ->where('subject_type', 'student')
                ->whereDate('attendance_date', '>=', $from)
                ->selectRaw("SUM(CASE WHEN status = 'unexcused' THEN 1 ELSE 0 END) as unexcused,
                             SUM(CASE WHEN status IN ('excused','unexcused') THEN 1 ELSE 0 END) as absences,
                             SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late")
                ->first();

            $behavior = BehaviorRecord::where('student_id', $student->id)
                ->whereDate('occurred_on', '>=', $from)
                ->selectRaw("SUM(CASE WHEN kind IN ('warning','violation') THEN 1 ELSE 0 END) as warnings, SUM(points) as points")
                ->first();

            $grades = $this->gradeTrend($student->id);
            $overdue = $this->overdueHomework($student);

            $reasons = [];
            $score = 0;

            if (($attendance->unexcused ?? 0) >= config('behavior.risk.unexcused_high', 3)) {
                $reasons[] = 'غیبت غیرموجه';
                $score += 3;
            }
            if (($attendance->absences ?? 0) >= config('behavior.risk.absences_medium', 5)) {
                $reasons[] = 'غیبت مکرر';
                $score += 1;
            }
            if (($behavior->warnings ?? 0) >= config('behavior.risk.warnings_high', 3)) {
                $reasons[] = 'تذکر/تخلف مکرر';
                $score += 3;
            }
            if ($grades['drop'] !== null && $grades['drop'] >= config('behavior.risk.grade_drop_medium', 2)) {
                $reasons[] = 'افت نمرات';
                $score += 3;
            }
            if ($overdue >= config('behavior.risk.overdue_medium', 3)) {
                $reasons[] = 'تکالیف عقب‌افتاده';
                $score += 1;
            }

            $level = $score >= 3 ? 'high' : ($score >= 1 ? 'medium' : 'low');
            if ($request->filled('level') && $request->query('level') !== $level) {
                continue;
            }

            $rows[] = [
                'student' => [
                    'id' => $student->id,
                    'full_name' => $student->full_name,
                    'student_code' => $student->student_code,
                ],
                'level' => $level,
                'score' => $score,
                'reasons' => $reasons,
                'metrics' => [
                    'absences' => (int) ($attendance->absences ?? 0),
                    'unexcused' => (int) ($attendance->unexcused ?? 0),
                    'late' => (int) ($attendance->late ?? 0),
                    'warnings' => (int) ($behavior->warnings ?? 0),
                    'behavior_points' => (int) ($behavior->points ?? 0),
                    'grade_recent' => $grades['recent'],
                    'grade_drop' => $grades['drop'],
                    'overdue_homework' => $overdue,
                ],
            ];
        }

        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);

        return response()->json([
            'window_days' => $days,
            'summary' => [
                'total' => count($rows),
                'high' => count(array_filter($rows, fn ($r) => $r['level'] === 'high')),
                'medium' => count(array_filter($rows, fn ($r) => $r['level'] === 'medium')),
                'low' => count(array_filter($rows, fn ($r) => $r['level'] === 'low')),
            ],
            'data' => array_slice($rows, 0, 200),
        ]);
    }

    /** میانگین ۶ نمره اخیر در مقابل ۶ نمره قبلی (در مقیاس ۲۰) */
    private function gradeTrend(int $studentId): array
    {
        $rows = DB::table('exam_scores as sc')
            ->join('exams as e', 'e.id', '=', 'sc.exam_id')
            ->where('sc.student_id', $studentId)
            ->where('e.status', 'approved')
            ->whereNotNull('sc.score')
            ->orderByDesc('e.exam_date')
            ->orderByDesc('sc.id')
            ->limit(12)
            ->get(['sc.score', 'e.max_score']);

        if ($rows->count() < 2) {
            return ['recent' => null, 'drop' => null];
        }

        $normalized = $rows->map(fn ($r) => $r->max_score > 0 ? ($r->score / $r->max_score) * 20 : 0)->values();
        $recent = $normalized->take(6);
        $previous = $normalized->slice(6);

        $recentAvg = round($recent->avg(), 2);
        $previousAvg = $previous->isNotEmpty() ? round($previous->avg(), 2) : null;

        return [
            'recent' => $recentAvg,
            'drop' => $previousAvg !== null ? round(max(0, $previousAvg - $recentAvg), 2) : null,
        ];
    }

    /** تکالیف سررسیدگذشته بدون پاسخ در ۳۰ روز اخیر */
    private function overdueHomework(Student $student): int
    {
        $classrooms = $student->classroomIds() ?: [0];

        return Homework::query()
            ->where(function ($w) use ($student, $classrooms) {
                $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classrooms))
                    ->orWhereIn('id', DB::table('homework_students')->where('student_id', $student->id)->select('homework_id'));
            })
            ->whereDate('due_at', '>=', Carbon::today()->subDays(30))
            ->whereDate('due_at', '<', Carbon::today())
            ->whereDoesntHave('submissions', fn ($q) => $q->where('student_id', $student->id))
            ->count();
    }
}
