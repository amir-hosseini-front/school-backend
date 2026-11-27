<?php

namespace App\Modules\Reports\Support;

use App\Modules\Reports\Support\Concerns\AcademicReports;
use App\Modules\Reports\Support\Concerns\OperationsReports;
use App\Support\Jalali;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * موتور گزارش‌ها: هر گزارش یک ساختار یکسان برمی‌گرداند
 * ['title', 'columns' => [[key,label,type]], 'rows' => [assoc], 'summary' => [[label,value]], 'chart' => ?array]
 * اجرا و خروجی‌ها (CSV/Excel/PDF-چاپ) روی همین ساختار کار می‌کنند.
 */
final class ReportEngine
{
    use AcademicReports;
    use OperationsReports;

    /** عبارت نمرهٔ نرمال‌شده (از ۲۰) برای جدول‌های s=exam_scores و e=exams */
    public const NORM = '(s.score * 20.0 / e.max_score)';

    public const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    /** @return array<int, array<string, mixed>> */
    public static function catalog(): array
    {
        $date = ['from', 'to'];

        return [
            ['key' => 'attendance_daily', 'group' => 'حضور و غیاب', 'title' => 'آمار حضور و غیاب روزانه', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id'],
                'description' => 'تعداد حاضر، تأخیر و غایب (موجه/غیرموجه) و درصد حضور هر روز'],
            ['key' => 'frequent_absentees', 'group' => 'حضور و غیاب', 'title' => 'غیبت‌های پرتکرار', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'min_absences'],
                'description' => 'دانش‌آموزانی که در بازه حداقل به تعداد مشخص غیبت داشته‌اند'],
            ['key' => 'grade_averages', 'group' => 'نمرات و پیشرفت', 'title' => 'میانگین نمرات کلاس و درس', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'subject_id', 'staff_id'],
                'description' => 'میانگین موزون (از ۲۰) و درصد قبولی آزمون‌های تأییدشده به‌تفکیک کلاس و درس'],
            ['key' => 'grade_trend', 'group' => 'نمرات و پیشرفت', 'title' => 'روند پیشرفت تحصیلی', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'subject_id'],
                'description' => 'میانگین نمرات به‌تفکیک ماه شمسی'],
            ['key' => 'at_risk_students', 'group' => 'نمرات و پیشرفت', 'title' => 'دانش‌آموزان در معرض افت تحصیلی', 'permission' => 'reports.view', 'filters' => ['grade_id', 'classroom_id', 'level', 'window_days'],
                'description' => 'ترکیب غیبت، افت نمره، تکالیف عقب‌افتاده و تذکرهای رفتاری'],
            ['key' => 'homework_pending', 'group' => 'تکالیف و آزمون‌ها', 'title' => 'تکالیف انجام‌نشده', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'subject_id', 'staff_id'],
                'description' => 'برای هر تکلیف سررسیدگذشته: تعداد مخاطب، تحویل‌شده و انجام‌نشده'],
            ['key' => 'exams_regular', 'group' => 'تکالیف و آزمون‌ها', 'title' => 'وضعیت آزمون‌ها و نتایج', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'subject_id', 'staff_id'],
                'description' => 'وضعیت ثبت/تأیید نمرات هر آزمون، میانگین و غیبت'],
            ['key' => 'exams_online', 'group' => 'تکالیف و آزمون‌ها', 'title' => 'آزمون‌های آنلاین', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id', 'classroom_id', 'subject_id', 'staff_id'],
                'description' => 'شرکت‌کنندگان، پاسخ‌های ثبت‌شده و میانگین درصد آزمون‌های آنلاین'],
            ['key' => 'teacher_performance', 'group' => 'معلمان', 'title' => 'عملکرد معلمان و جلسات تدریس', 'permission' => 'reports.view', 'filters' => [...$date, 'staff_id'],
                'description' => 'جلسات برگزارشده/برگزارنشده، تکالیف، آزمون‌ها و میانگین نمرهٔ هر معلم'],
            ['key' => 'compare_classrooms', 'group' => 'مقایسه', 'title' => 'مقایسهٔ پایه‌ها و کلاس‌ها', 'permission' => 'reports.view', 'filters' => [...$date, 'grade_id'],
                'description' => 'میانگین نمره، درصد حضور و تحویل تکالیف هر کلاس'],
            ['key' => 'classroom_capacity', 'group' => 'منابع', 'title' => 'ظرفیت و استفادهٔ کلاس‌ها', 'permission' => 'reports.view', 'filters' => ['grade_id'],
                'description' => 'ظرفیت، تعداد دانش‌آموز، درصد اشغال و ساعت‌های هفتگی برنامه'],
            ['key' => 'finance_monthly', 'group' => 'مالی', 'title' => 'درآمد و هزینهٔ ماهانه', 'permission' => 'reports.finance', 'filters' => $date,
                'description' => 'دریافتی‌ها، هزینه‌ها و خالص به‌تفکیک ماه شمسی + مانده شهریه'],
            ['key' => 'finance_debtors', 'group' => 'مالی', 'title' => 'بدهکاران شهریه', 'permission' => 'reports.finance', 'filters' => ['grade_id', 'classroom_id'],
                'description' => 'دانش‌آموزان دارای مانده شهریه (مبلغ قابل پرداخت منهای پرداخت‌ها)'],
            ['key' => 'payroll_summary', 'group' => 'مالی', 'title' => 'حقوق و کارکرد کارکنان', 'permission' => 'reports.finance', 'filters' => ['jalali_year', 'jalali_month'],
                'description' => 'جمع حقوق، کسورات، خالص و ساعت کارکرد (فیش‌های نهایی/پرداخت‌شده)'],
            ['key' => 'user_activity', 'group' => 'سامانه', 'title' => 'فعالیت کاربران سامانه', 'permission' => 'reports.manage', 'filters' => $date,
                'description' => 'تعداد رویدادهای ثبت‌شده، روزهای فعالیت و آخرین ورود هر کاربر'],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function def(string $key): ?array
    {
        foreach (self::catalog() as $d) {
            if ($d['key'] === $key) {
                return $d;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $f */
    public static function run(string $key, array $f): array
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        return match ($key) {
            'attendance_daily' => self::attendanceDaily($f),
            'frequent_absentees' => self::frequentAbsentees($f),
            'grade_averages' => self::gradeAverages($f),
            'grade_trend' => self::gradeTrend($f),
            'at_risk_students' => self::atRiskStudents($f),
            'homework_pending' => self::homeworkPending($f),
            'exams_regular' => self::examsRegular($f),
            'exams_online' => self::examsOnline($f),
            'teacher_performance' => self::teacherPerformance($f),
            'compare_classrooms' => self::compareClassrooms($f),
            'classroom_capacity' => self::classroomCapacity($f),
            'finance_monthly' => self::financeMonthly($f),
            'finance_debtors' => self::financeDebtors($f),
            'payroll_summary' => self::payrollSummary($f),
            'user_activity' => self::userActivity($f),
            default => abort(404, 'گزارش نامعتبر است.'),
        };
    }

    // ---------- ابزارهای مشترک ----------

    public static function sid(): int
    {
        return (int) SchoolContext::id();
    }

    public static function maxRows(): int
    {
        return (int) config('reports.max_rows', 2000);
    }

    /** @return array{0: string, 1: string} */
    public static function period(array $f, int $defaultDays = 30): array
    {
        $to = ! empty($f['to']) ? Carbon::parse($f['to']) : Carbon::today();
        $from = ! empty($f['from']) ? Carbon::parse($f['from']) : $to->copy()->subDays($defaultDays - 1);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->toDateString(), $to->toDateString()];
    }

    /** شناسهٔ کلاس‌های مشمول فیلتر؛ null یعنی همهٔ کلاس‌ها @return array<int, int>|null */
    public static function classroomIds(array $f): ?array
    {
        if (! empty($f['classroom_id'])) {
            return [(int) $f['classroom_id']];
        }
        if (! empty($f['grade_id'])) {
            $ids = DB::table('classrooms')->where('school_id', self::sid())->where('grade_id', (int) $f['grade_id'])->pluck('id')->map(fn ($v) => (int) $v)->all();

            return $ids ?: [0];
        }

        return null;
    }

    /** @return array<int, string> */
    public static function names(string $table, string $col = 'name'): array
    {
        return DB::table($table)->where('school_id', self::sid())->pluck($col, 'id')->map(fn ($v) => (string) $v)->all();
    }

    /** @return array<int, string> نام کامل کارکنان */
    public static function staffNames(): array
    {
        return DB::table('staff')->where('school_id', self::sid())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($s) => [(int) $s->id => trim($s->first_name.' '.$s->last_name)])->all();
    }

    public static function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    /** @param array<int, array<string, mixed>> $columns @param array<int, array<string, mixed>> $rows */
    public static function out(string $title, array $columns, array $rows, array $summary = [], ?array $chart = null): array
    {
        return ['title' => $title, 'columns' => $columns, 'rows' => array_values($rows), 'summary' => $summary, 'chart' => $chart];
    }

    public static function pct(float|int|null $num, float|int|null $den): ?float
    {
        return $den ? round(((float) $num / (float) $den) * 100, 1) : null;
    }

    public static function jalaliYm(string $date): array
    {
        $c = Carbon::parse($date);
        [$jy, $jm] = Jalali::fromGregorian((int) $c->year, (int) $c->month, (int) $c->day);

        return [(int) $jy, (int) $jm];
    }

    public static function jalaliLabel(int $jy, int $jm): string
    {
        return self::MONTHS[$jm - 1].' '.$jy;
    }

    public static function currentYearId(): ?int
    {
        $id = DB::table('academic_years')->where('school_id', self::sid())->where('is_current', true)->value('id');

        return $id ? (int) $id : null;
    }
}
