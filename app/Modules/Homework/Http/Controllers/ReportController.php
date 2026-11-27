<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\Homework\Support\HomeworkAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /** میزان انجام تکالیف هر دانش‌آموز در یک بازه (مثلاً ترم) و فهرست دانش‌آموزان عقب‌افتاده */
    public function completion(Request $request): JsonResponse
    {
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', SchoolContext::id())],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'min_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_missing' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        abort_unless(HomeworkAccess::teaches((int) $d['classroom_id']), 403, 'این کلاس به شما تخصیص داده نشده است.');

        $from = $d['from'] ?? now()->subDays(90)->toDateString();
        $to = $d['to'] ?? now()->toDateString();
        $minPercent = (int) ($d['min_percent'] ?? 60);
        $maxMissing = (int) ($d['max_missing'] ?? 3);

        // فقط تکالیفی که مهلتشان گذشته است
        $homeworks = Homework::where('classroom_id', $d['classroom_id'])
            ->whereDate('due_at', '>=', $from)->whereDate('due_at', '<=', $to)->where('due_at', '<=', now())
            ->when(! HomeworkAccess::isManager(), fn ($q) => $q->where('staff_id', HomeworkAccess::staffId() ?? 0))
            ->get(['id', 'target', 'max_score']);

        $pivot = DB::table('homework_students')->whereIn('homework_id', $homeworks->pluck('id'))->get()->groupBy('homework_id')
            ->map(fn ($g) => $g->pluck('student_id')->all());
        $subs = HomeworkSubmission::whereIn('homework_id', $homeworks->pluck('id'))->get()->groupBy('student_id');

        $students = Student::inClassroom((int) $d['classroom_id'])->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code']);

        $rows = $students->map(function ($s) use ($homeworks, $pivot, $subs, $minPercent, $maxMissing) {
            $mine = $homeworks->filter(fn ($h) => $h->target === 'class' || in_array($s->id, $pivot[$h->id] ?? [], true));
            $bySub = ($subs[$s->id] ?? collect())->keyBy('homework_id');

            $assigned = $mine->count();
            $done = $mine->filter(fn ($h) => in_array($bySub[$h->id]->status ?? 'not_done', ['submitted', 'reviewed', 'needs_revision'], true));
            $late = $done->filter(fn ($h) => $bySub[$h->id]->is_late)->count();
            $reviewed = $mine->filter(fn ($h) => ($bySub[$h->id]->status ?? '') === 'reviewed');

            $ratios = $reviewed->filter(fn ($h) => $h->max_score > 0 && $bySub[$h->id]->score !== null)
                ->map(fn ($h) => $bySub[$h->id]->score / $h->max_score * 100);

            $percent = $assigned ? round($done->count() / $assigned * 100, 1) : null;
            $missing = $assigned - $done->count();

            return [
                'student_id' => $s->id,
                'name' => $s->full_name,
                'code' => $s->student_code,
                'assigned' => $assigned,
                'submitted' => $done->count(),
                'late' => $late,
                'missing' => $missing,
                'average_score_percent' => $ratios->isNotEmpty() ? round($ratios->avg(), 1) : null,
                'percent' => $percent,
                'behind' => $assigned > 0 && ($percent < $minPercent || $missing >= $maxMissing),
            ];
        })->sortBy(fn ($r) => $r['percent'] ?? 101)->values();

        return response()->json([
            'from' => $from,
            'to' => $to,
            'homework_count' => $homeworks->count(),
            'thresholds' => ['min_percent' => $minPercent, 'max_missing' => $maxMissing],
            'data' => $rows,
        ]);
    }
}
