<?php

namespace App\Modules\Grades\Support;

use App\Models\School;
use App\Modules\Grades\Models\PromotionRule;
use App\Modules\Grades\Models\StudentReward;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/** ساخت داده کارنامه میان‌ترم یا پایان‌ترم یک دانش‌آموز (فقط از نمره‌های تأییدشده) */
final class ReportCardBuilder
{
    public const TEMPLATE_DEFAULTS = [
        'title' => 'کارنامه تحصیلی',
        'header' => '',
        'footer' => '',
        'principal' => '',
        'show_rank' => true,
        'show_class_average' => true,
    ];

    public static function template(): array
    {
        $school = School::find(SchoolContext::id());

        return array_merge(self::TEMPLATE_DEFAULTS, ($school?->settings ?? [])['report_card'] ?? []) + ['school_name' => $school?->name];
    }

    public static function build(Student $student, Term $term, string $kind): array
    {
        $student->loadMissing(['grade:id,name,stage_id,sort_order', 'classroom:id,name']);
        $period = $kind === 'midterm' ? 'midterm' : 'all';

        $stageId = $student->grade?->stage_id;
        $scheme = GradeCalculator::scheme($stageId);

        // هم‌کلاسی‌ها برای میانگین کلاس و رتبه (یک کوئری)
        $classmates = $student->current_classroom_id
            ? Student::where('current_classroom_id', $student->current_classroom_id)->where('status', 'active')->pluck('id')->map(fn ($v) => (int) $v)->all()
            : [];
        if (! in_array($student->id, $classmates, true)) {
            $classmates[] = $student->id;
        }

        $rows = GradeCalculator::termRows($classmates, $term->id);
        $mine = $rows->get($student->id) ?? collect();

        // نمره هر درس برای همه هم‌کلاسی‌ها
        $classFinals = [];
        $termAverages = [];
        foreach ($classmates as $sid) {
            $res = GradeCalculator::termAverage($rows->get($sid), $scheme, $period);
            $termAverages[$sid] = $res['average'];
            foreach ($res['finals'] as $subjectId => $final) {
                $classFinals[$subjectId][$sid] = $final;
            }
        }

        $subjects = Subject::whereIn('id', $mine->keys())->get()->keyBy('id');
        $credits = GradeCalculator::credits($mine->keys()->map(fn ($v) => (int) $v)->all());

        $subjectRows = [];
        $finals = [];
        foreach ($mine as $subjectId => $subjectRowsCollection) {
            $result = GradeCalculator::subjectFinal($subjectRowsCollection, $scheme, $period);
            $finals[(int) $subjectId] = $result['final'];

            $classValues = array_values(array_filter($classFinals[$subjectId] ?? [], fn ($v) => $v !== null));

            $subjectRows[] = [
                'subject_id' => (int) $subjectId,
                'name' => $subjects[$subjectId]->name ?? '—',
                'credits' => $credits[(int) $subjectId] ?? 1,
                'final' => $result['final'],
                'level' => GradeCalculator::levelLabel($result['final'], $scheme),
                'passed' => $result['final'] === null ? null : $result['final'] >= $scheme['pass'] - 1e-9,
                'complete' => $result['complete'],
                'class_average' => $classValues ? round(array_sum($classValues) / count($classValues), $scheme['decimals']) : null,
                'exams' => $result['items'],
            ];
        }
        usort($subjectRows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        $classAverages = array_values(array_filter($termAverages, fn ($v) => $v !== null));
        $ranks = GradeCalculator::ranks($termAverages);

        $data = [
            'kind' => $kind,
            'template' => self::template(),
            'student' => [
                'id' => $student->id,
                'name' => $student->full_name,
                'code' => $student->student_code,
                'national_id' => $student->national_id,
                'father_name' => $student->father_name,
                'grade' => $student->grade?->name,
                'classroom' => $student->classroom?->name,
            ],
            'term' => ['id' => $term->id, 'title' => $term->title, 'starts_on' => $term->starts_on?->format('Y-m-d'), 'ends_on' => $term->ends_on?->format('Y-m-d')],
            'academic_year' => ['id' => $term->academic_year_id, 'title' => $term->academicYear?->title],
            'scheme' => ['type' => $scheme['type'], 'max' => $scheme['max'], 'pass' => $scheme['pass'], 'decimals' => $scheme['decimals']],
            'subjects' => $subjectRows,
            'term_average' => $termAverages[$student->id] ?? null,
            'term_level' => GradeCalculator::levelLabel($termAverages[$student->id] ?? null, $scheme),
            'class_average' => $classAverages ? round(array_sum($classAverages) / count($classAverages), $scheme['decimals']) : null,
            'rank' => $ranks[$student->id] ?? null,
            'class_size' => count($classAverages),
            'attendance' => self::attendance($student->id, $term),
            'rewards' => self::rewards($student->id, $term),
            'year' => null,
            'result' => null,
            'generated_at' => now()->toIso8601String(),
        ];

        if ($kind === 'final') {
            $year = GradeCalculator::yearAverage($student->id, $term->academic_year_id, $scheme);
            $failed = collect($year['subjects'])->filter(fn ($f) => $f < $scheme['pass'] - 1e-9)->count();
            $data['year'] = ['average' => $year['average'], 'failed_subjects' => $failed];

            $isLastTerm = Term::where('academic_year_id', $term->academic_year_id)->orderByDesc('ends_on')->value('id') === $term->id;
            if ($isLastTerm && $year['average'] !== null) {
                $data['result'] = self::result($student, $stageId, $scheme, $year['average'], $failed, $data['attendance']);
            }
        }

        return $data;
    }

    private static function attendance(int $studentId, Term $term): ?array
    {
        if (! Schema::hasTable('daily_attendances')) {
            return null;
        }

        $records = \App\Modules\Attendance\Models\DailyAttendance::where('student_id', $studentId)
            ->whereBetween('attendance_date', [$term->starts_on, $term->ends_on])
            ->get(['status', 'early_leave']);

        $days = $records->count();
        if ($days === 0) {
            return null;
        }

        $present = $records->whereIn('status', ['present', 'late'])->count();

        return [
            'days' => $days,
            'late' => $records->where('status', 'late')->count(),
            'excused' => $records->where('status', 'excused')->count(),
            'unexcused' => $records->where('status', 'unexcused')->count(),
            'percent' => round($present / $days * 100, 1),
        ];
    }

    private static function rewards(int $studentId, Term $term): array
    {
        $items = StudentReward::where('student_id', $studentId)->whereBetween('reward_date', [$term->starts_on, $term->ends_on])->get(['title', 'points']);

        return ['count' => $items->count(), 'points' => (int) $items->sum('points'), 'titles' => $items->pluck('title')->take(5)->values()->all()];
    }

    /** نتیجه سال تحصیلی طبق قوانین ارتقا: promoted | failed | graduated */
    private static function result(Student $student, ?int $stageId, array $scheme, float $yearAverage, int $failed, ?array $attendance): array
    {
        $rule = $stageId ? PromotionRule::where('stage_id', $stageId)->first() : null;
        $minAverage = $rule?->min_year_average ?? $scheme['pass'];
        $maxFailed = $rule?->max_failed_subjects ?? 0;
        $minAttendance = $rule?->min_attendance_percent;

        $reasons = [];
        if ($yearAverage < $minAverage - 1e-9) {
            $reasons[] = 'معدل سال کمتر از حد نصاب است.';
        }
        if ($failed > $maxFailed) {
            $reasons[] = 'تعداد دروس مردودی بیشتر از حد مجاز است.';
        }
        if ($minAttendance !== null && $attendance && $attendance['percent'] < $minAttendance) {
            $reasons[] = 'درصد حضور کمتر از حد مجاز است.';
        }

        if ($reasons) {
            return ['status' => 'failed', 'reasons' => $reasons];
        }

        $isLastGrade = $stageId && $student->current_grade_id
            && Grade::where('stage_id', $stageId)->orderByDesc('sort_order')->orderByDesc('id')->value('id') === $student->current_grade_id;

        return ['status' => $isLastGrade ? 'graduated' : 'promoted', 'reasons' => []];
    }
}
