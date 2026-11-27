<?php

namespace App\Modules\Reports\Support;

use App\Modules\Reports\Models\ReportKpi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** شاخص‌های لحظه‌ای مدرسه: منبع داشبورد و KPIهای اختصاصی */
final class Metrics
{
    /** @return array<string, array{label: string, unit: string, permission: string, higher: bool}> */
    public static function catalog(): array
    {
        return [
            'attendance_rate_30d' => ['label' => 'درصد حضور دانش‌آموزان (۳۰ روز اخیر)', 'unit' => '%', 'permission' => 'reports.view', 'higher' => true],
            'unexcused_absences_30d' => ['label' => 'غیبت غیرموجه (۳۰ روز اخیر)', 'unit' => 'مورد', 'permission' => 'reports.view', 'higher' => false],
            'avg_score_90d' => ['label' => 'میانگین نمرات (۹۰ روز اخیر، از ۲۰)', 'unit' => '', 'permission' => 'reports.view', 'higher' => true],
            'pass_rate_90d' => ['label' => 'درصد قبولی نمره‌ها (۹۰ روز اخیر)', 'unit' => '%', 'permission' => 'reports.view', 'higher' => true],
            'homework_delivery_30d' => ['label' => 'درصد تحویل تکالیف (۳۰ روز اخیر)', 'unit' => '%', 'permission' => 'reports.view', 'higher' => true],
            'high_risk_students' => ['label' => 'دانش‌آموزان پرخطر', 'unit' => 'نفر', 'permission' => 'reports.view', 'higher' => false],
            'teacher_session_rate_30d' => ['label' => 'درصد برگزاری جلسات تدریس (۳۰ روز اخیر)', 'unit' => '%', 'permission' => 'reports.view', 'higher' => true],
            'capacity_utilization' => ['label' => 'درصد اشغال ظرفیت کلاس‌ها', 'unit' => '%', 'permission' => 'reports.view', 'higher' => true],
            'students_count' => ['label' => 'تعداد دانش‌آموزان فعال', 'unit' => 'نفر', 'permission' => 'reports.view', 'higher' => true],
            'teachers_count' => ['label' => 'تعداد معلمان فعال', 'unit' => 'نفر', 'permission' => 'reports.view', 'higher' => true],
            'classrooms_count' => ['label' => 'تعداد کلاس‌های فعال', 'unit' => 'کلاس', 'permission' => 'reports.view', 'higher' => true],
            'fee_collection_rate' => ['label' => 'درصد وصول شهریه', 'unit' => '%', 'permission' => 'reports.finance', 'higher' => true],
            'fee_outstanding' => ['label' => 'مانده شهریه', 'unit' => 'ریال', 'permission' => 'reports.finance', 'higher' => false],
        ];
    }

    /** @return array{metrics: array<string, float|int|null>, dashboard: array<string, mixed>} */
    public static function snapshot(bool $fresh = false): array
    {
        $key = 'reports:snapshot:'.ReportEngine::sid();
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, (int) config('reports.dashboard_cache_seconds', 300), fn () => self::compute());
    }

    /** وضعیت یک KPI نسبت به هدف: ok | warn | bad | unknown */
    public static function evaluate(ReportKpi $k, ?float $value): string
    {
        if ($value === null) {
            return 'unknown';
        }
        $gte = $k->comparator === 'gte';
        if ($gte ? $value >= (float) $k->target : $value <= (float) $k->target) {
            return 'ok';
        }
        if ($k->warn_threshold !== null && ($gte ? $value >= (float) $k->warn_threshold : $value <= (float) $k->warn_threshold)) {
            return 'warn';
        }

        return 'bad';
    }

    private static function compute(): array
    {
        $sid = ReportEngine::sid();
        $today = Carbon::today();
        $d30 = $today->copy()->subDays(29)->toDateString();
        $d90 = $today->copy()->subDays(89)->toDateString();
        $t = $today->toDateString();

        $students = (int) DB::table('students')->where('school_id', $sid)->where('status', 'active')->count();
        $teachers = (int) DB::table('staff')->where('school_id', $sid)->where('status', 'active')->where('staff_type', 'teacher')->count();

        // حضور و غیاب
        $att = ReportEngine::attendanceDaily(['from' => $d30, 'to' => $t]);
        $rows = $att['rows'];
        $total = array_sum(array_column($rows, 'total'));
        $attended = array_sum(array_column($rows, 'present')) + array_sum(array_column($rows, 'late'));
        $unexcused = array_sum(array_column($rows, 'unexcused'));
        $todayRow = collect($rows)->firstWhere('date', $t);
        $trendRows = array_slice($rows, -14);

        // نمرات
        $norm = ReportEngine::NORM;
        $over = ReportEngine::scoreQuery(['from' => $d90, 'to' => $t])
            ->selectRaw("SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as a, SUM(CASE WHEN $norm >= 10 THEN 1 ELSE 0 END) * 100.0 / COUNT(*) as p, COUNT(*) as n")->first();
        $byGrade = ReportEngine::scoreQuery(['from' => $d90, 'to' => $t])
            ->join('classrooms as c', 'c.id', '=', 'e.classroom_id')->join('grades as g', 'g.id', '=', 'c.grade_id')->groupBy('g.id', 'g.name', 'g.sort_order')->orderBy('g.sort_order')
            ->selectRaw("g.name as gname, SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as a")->get();

        // تکالیف
        $hw = ReportEngine::homeworkStats(['from' => $d30, 'to' => $t]);
        $hwAud = $hw->sum('audience');
        $hwDel = $hw->sum('delivered');

        // ریسک و غیبت‌های پرتکرار
        $risk = ReportEngine::atRiskStudents([]);
        $high = count(array_filter($risk['rows'], fn ($r) => $r['level'] === 'پرخطر'));
        $abs = ReportEngine::frequentAbsentees(['from' => $d30, 'to' => $t, 'min_absences' => 3]);

        // جلسات تدریس
        $ses = DB::table('class_sessions')->where('school_id', $sid)->whereBetween('session_date', [$d30, $t])
            ->selectRaw("SUM(CASE WHEN status = 'held' THEN 1 ELSE 0 END) as h, SUM(CASE WHEN status = 'not_held' THEN 1 ELSE 0 END) as n")->first();
        $sessionRate = ReportEngine::pct((int) ($ses->h ?? 0), (int) ($ses->h ?? 0) + (int) ($ses->n ?? 0));

        // ظرفیت
        $cap = ReportEngine::classroomCapacity([]);
        $capSummary = collect($cap['summary'])->pluck('value', 'label');

        // آزمون‌های پیش‌رو
        $soon = Carbon::today()->addDays(7)->toDateString();
        $upExams = (int) DB::table('exams')->where('school_id', $sid)->whereBetween('exam_date', [$t, $soon])->count();
        $upOnline = (int) DB::table('online_exams')->where('school_id', $sid)->where('is_published', true)->whereDate('starts_at', '>=', $t)->whereDate('starts_at', '<=', $soon)->count();

        // مالی
        $fin = ReportEngine::financeMonthly(['from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $t]);
        $finSum = collect($fin['summary'])->pluck('value', 'label');

        $metrics = [
            'attendance_rate_30d' => ReportEngine::pct($attended, $total),
            'unexcused_absences_30d' => $unexcused,
            'avg_score_90d' => $over?->a !== null ? round((float) $over->a, 2) : null,
            'pass_rate_90d' => $over?->p !== null ? round((float) $over->p, 1) : null,
            'homework_delivery_30d' => ReportEngine::pct($hwDel, $hwAud),
            'high_risk_students' => $high,
            'teacher_session_rate_30d' => $sessionRate,
            'capacity_utilization' => $capSummary['درصد اشغال کل'] ?? null,
            'students_count' => $students,
            'teachers_count' => $teachers,
            'classrooms_count' => count($cap['rows']),
            'fee_collection_rate' => $finSum['درصد وصول شهریه'] ?? null,
            'fee_outstanding' => $finSum['مانده شهریه (کل)'] ?? null,
        ];

        $dashboard = [
            'generated_at' => now()->toIso8601String(),
            'counts' => ['students' => $students, 'teachers' => $teachers, 'classrooms' => count($cap['rows'])],
            'attendance_today' => $todayRow ? ['total' => $todayRow['total'], 'attended' => $todayRow['present'] + $todayRow['late'], 'absent' => $todayRow['excused'] + $todayRow['unexcused'], 'late' => $todayRow['late'], 'rate' => $todayRow['rate']] : null,
            'attendance_trend' => $trendRows ? ['type' => 'line', 'max' => 100, 'labels' => array_column($trendRows, 'date'), 'series' => [['name' => 'درصد حضور', 'values' => array_column($trendRows, 'rate')]]] : null,
            'scores' => [
                'avg' => $metrics['avg_score_90d'], 'pass_rate' => $metrics['pass_rate_90d'],
                'by_grade' => $byGrade->isNotEmpty() ? ['type' => 'bar', 'max' => 20, 'labels' => $byGrade->pluck('gname')->all(), 'series' => [['name' => 'میانگین نمرات', 'values' => $byGrade->map(fn ($g) => $g->a !== null ? round((float) $g->a, 2) : null)->all()]]] : null,
            ],
            'homework' => ['delivery_rate' => $metrics['homework_delivery_30d'], 'pending' => $hwAud - $hwDel],
            'risk' => ['high' => $high, 'medium' => count($risk['rows']) - $high, 'top' => array_slice($risk['rows'], 0, 8)],
            'absentees' => array_slice($abs['rows'], 0, 6),
            'sessions' => ['held_rate' => $sessionRate],
            'upcoming' => ['exams' => $upExams, 'online_exams' => $upOnline],
            'capacity' => ['utilization' => $metrics['capacity_utilization'], 'capacity' => $capSummary['کل ظرفیت'] ?? 0, 'students' => $capSummary['کل دانش‌آموزان'] ?? 0],
            'finance' => [
                'month_income' => $finSum['جمع دریافتی'] ?? 0, 'month_expense' => $finSum['جمع هزینه'] ?? 0,
                'outstanding' => $metrics['fee_outstanding'], 'collection_rate' => $metrics['fee_collection_rate'],
            ],
        ];

        return ['metrics' => $metrics, 'dashboard' => $dashboard];
    }
}
