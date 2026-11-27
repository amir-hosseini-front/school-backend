<?php

namespace App\Modules\Reports\Support\Concerns;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** گزارش‌های معلمان، مقایسه، منابع، مالی، حقوق و فعالیت کاربران */
trait OperationsReports
{
    // ---------- معلمان ----------

    public static function teacherPerformance(array $f): array
    {
        [$from, $to] = self::period($f);
        $yearId = self::currentYearId();

        $sq = DB::table('staff')->where('school_id', self::sid())->where('status', 'active')->where('staff_type', 'teacher');
        if (! empty($f['staff_id'])) {
            $sq->where('id', (int) $f['staff_id']);
        }
        $teachers = $sq->orderBy('last_name')->limit(self::maxRows())->get(['id', 'first_name', 'last_name']);
        $ids = $teachers->pluck('id')->map(fn ($v) => (int) $v)->all() ?: [0];

        $assign = DB::table('teaching_assignments')->where('school_id', self::sid())->whereIn('staff_id', $ids)
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->selectRaw('staff_id, SUM(weekly_hours) as hours, COUNT(DISTINCT classroom_id) as classes')->groupBy('staff_id')->get()->keyBy('staff_id');

        $sessions = DB::table('class_sessions')->where('school_id', self::sid())->whereIn('staff_id', $ids)->whereBetween('session_date', [$from, $to])
            ->selectRaw("staff_id, SUM(CASE WHEN status = 'held' THEN 1 ELSE 0 END) as held, SUM(CASE WHEN status = 'not_held' THEN 1 ELSE 0 END) as not_held")
            ->groupBy('staff_id')->get()->keyBy('staff_id');

        $homeworks = DB::table('homeworks')->where('school_id', self::sid())->whereIn('staff_id', $ids)->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->selectRaw('staff_id, COUNT(*) as n')->groupBy('staff_id')->pluck('n', 'staff_id');

        $exams = DB::table('exams')->where('school_id', self::sid())->whereIn('staff_id', $ids)->whereBetween('exam_date', [$from, $to])
            ->selectRaw("staff_id, COUNT(*) as n, SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved")->groupBy('staff_id')->get()->keyBy('staff_id');

        $norm = self::NORM;
        $avg = self::scoreQuery(['from' => $from, 'to' => $to])->whereIn('e.staff_id', $ids)->groupBy('e.staff_id')
            ->selectRaw("e.staff_id as sid, SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as a")->get()->keyBy('sid');

        $rows = [];
        $heldAll = 0;
        $notHeldAll = 0;
        foreach ($teachers as $t) {
            $a = $assign->get($t->id);
            $s = $sessions->get($t->id);
            $held = (int) ($s->held ?? 0);
            $notHeld = (int) ($s->not_held ?? 0);
            $heldAll += $held;
            $notHeldAll += $notHeld;
            $e = $exams->get($t->id);
            $rows[] = [
                'teacher' => trim($t->first_name.' '.$t->last_name), 'weekly_hours' => round((float) ($a->hours ?? 0), 1), 'classes' => (int) ($a->classes ?? 0),
                'held' => $held, 'not_held' => $notHeld, 'held_rate' => self::pct($held, $held + $notHeld),
                'homeworks' => (int) ($homeworks[$t->id] ?? 0), 'exams' => (int) ($e->n ?? 0), 'exams_approved' => (int) ($e->approved ?? 0),
                'avg_score' => isset($avg[$t->id]) && $avg[$t->id]->a !== null ? round((float) $avg[$t->id]->a, 2) : null,
            ];
        }

        return self::out('عملکرد معلمان و جلسات تدریس', [
            self::col('teacher', 'معلم'), self::col('weekly_hours', 'ساعت هفتگی', 'number'), self::col('classes', 'کلاس', 'number'),
            self::col('held', 'جلسهٔ برگزارشده', 'number'), self::col('not_held', 'برگزارنشده', 'number'), self::col('held_rate', 'درصد برگزاری', 'percent'),
            self::col('homeworks', 'تکلیف', 'number'), self::col('exams', 'آزمون', 'number'), self::col('exams_approved', 'آزمون تأییدشده', 'number'), self::col('avg_score', 'میانگین نمرات (از ۲۰)', 'number'),
        ], $rows, [
            ['label' => 'تعداد معلمان', 'value' => count($rows), 'type' => 'number'],
            ['label' => 'درصد برگزاری جلسات', 'value' => self::pct($heldAll, $heldAll + $notHeldAll), 'type' => 'percent'],
            ['label' => 'جلسات برگزارنشده', 'value' => $notHeldAll, 'type' => 'number'],
        ]);
    }

    // ---------- مقایسه و منابع ----------

    public static function compareClassrooms(array $f): array
    {
        [$from, $to] = self::period($f, 90);
        $f['from'] = $from;
        $f['to'] = $to;
        $cls = self::classroomIds($f);

        $q = DB::table('classrooms')->where('school_id', self::sid())->where('is_active', true)->where('type', 'main');
        if ($cls !== null) {
            $q->whereIn('id', $cls);
        }
        $classrooms = $q->orderBy('grade_id')->orderBy('name')->get(['id', 'name', 'grade_id']);
        $grades = self::names('grades');

        $students = DB::table('students')->where('school_id', self::sid())->where('status', 'active')->whereNotNull('current_classroom_id')
            ->selectRaw('current_classroom_id as cid, COUNT(*) as c')->groupBy('current_classroom_id')->pluck('c', 'cid');

        $norm = self::NORM;
        $avg = self::scoreQuery($f)->groupBy('e.classroom_id')
            ->selectRaw("e.classroom_id as cid, SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as a")->get()->keyBy('cid');

        $att = DB::table('daily_attendances')->where('school_id', self::sid())->where('subject_type', 'student')->whereBetween('attendance_date', [$from, $to])
            ->selectRaw("classroom_id as cid, COUNT(*) as total, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) as ok")->groupBy('classroom_id')->get()->keyBy('cid');

        $hw = self::homeworkStats($f)->groupBy('cid')->map(fn ($g) => ['aud' => $g->sum('audience'), 'del' => $g->sum('delivered')]);

        $rows = [];
        $byGrade = [];
        foreach ($classrooms as $c) {
            $a = isset($avg[$c->id]) && $avg[$c->id]->a !== null ? round((float) $avg[$c->id]->a, 2) : null;
            $rate = isset($att[$c->id]) ? self::pct($att[$c->id]->ok, $att[$c->id]->total) : null;
            $h = $hw->get($c->id);
            $hwRate = $h ? self::pct($h['del'], $h['aud']) : null;
            $rows[] = ['grade' => $grades[$c->grade_id] ?? '—', 'classroom' => $c->name, 'students' => (int) ($students[$c->id] ?? 0), 'avg_score' => $a, 'attendance_rate' => $rate, 'homework_rate' => $hwRate];
            if ($a !== null) {
                $byGrade[$grades[$c->grade_id] ?? '—'][] = $a;
            }
        }

        $summary = [];
        foreach ($byGrade as $g => $list) {
            $summary[] = ['label' => 'میانگین '.$g, 'value' => round(array_sum($list) / count($list), 2), 'type' => 'number'];
        }

        $withAvg = array_values(array_filter($rows, fn ($r) => $r['avg_score'] !== null));

        return self::out('مقایسهٔ پایه‌ها و کلاس‌ها', [
            self::col('grade', 'پایه'), self::col('classroom', 'کلاس'), self::col('students', 'دانش‌آموز', 'number'),
            self::col('avg_score', 'میانگین نمرات (از ۲۰)', 'number'), self::col('attendance_rate', 'درصد حضور', 'percent'), self::col('homework_rate', 'درصد تحویل تکلیف', 'percent'),
        ], $rows, $summary, $withAvg ? [
            'type' => 'bar', 'max' => 20, 'labels' => array_column($withAvg, 'classroom'), 'series' => [['name' => 'میانگین نمرات', 'values' => array_column($withAvg, 'avg_score')]],
        ] : null);
    }

    public static function classroomCapacity(array $f): array
    {
        $yearId = self::currentYearId();
        $q = DB::table('classrooms')->where('school_id', self::sid())->where('is_active', true)->where('type', 'main');
        if ($yearId) {
            $q->where('academic_year_id', $yearId);
        }
        if (! empty($f['grade_id'])) {
            $q->where('grade_id', (int) $f['grade_id']);
        }
        $classrooms = $q->orderBy('grade_id')->orderBy('name')->get(['id', 'name', 'grade_id', 'capacity']);
        $grades = self::names('grades');

        $students = DB::table('students')->where('school_id', self::sid())->where('status', 'active')->whereNotNull('current_classroom_id')
            ->selectRaw('current_classroom_id as cid, COUNT(*) as c')->groupBy('current_classroom_id')->pluck('c', 'cid');
        $slots = DB::table('timetable_slots')->where('school_id', self::sid())->when($yearId, fn ($x) => $x->where('academic_year_id', $yearId))
            ->selectRaw('classroom_id as cid, COUNT(*) as c')->groupBy('classroom_id')->pluck('c', 'cid');

        $rows = [];
        $capTotal = 0;
        $stuTotal = 0;
        foreach ($classrooms as $c) {
            $n = (int) ($students[$c->id] ?? 0);
            $cap = (int) $c->capacity;
            $capTotal += $cap;
            $stuTotal += $n;
            $rows[] = [
                'grade' => $grades[$c->grade_id] ?? '—', 'classroom' => $c->name, 'capacity' => $cap, 'students' => $n,
                'free' => $cap > 0 ? max(0, $cap - $n) : null, 'utilization' => $cap > 0 ? self::pct($n, $cap) : null, 'weekly_slots' => (int) ($slots[$c->id] ?? 0),
            ];
        }

        return self::out('ظرفیت و استفادهٔ کلاس‌ها', [
            self::col('grade', 'پایه'), self::col('classroom', 'کلاس'), self::col('capacity', 'ظرفیت', 'number'), self::col('students', 'دانش‌آموز', 'number'),
            self::col('free', 'جای خالی', 'number'), self::col('utilization', 'درصد اشغال', 'percent'), self::col('weekly_slots', 'ساعت‌های برنامهٔ هفتگی', 'number'),
        ], $rows, [
            ['label' => 'کل ظرفیت', 'value' => $capTotal, 'type' => 'number'],
            ['label' => 'کل دانش‌آموزان', 'value' => $stuTotal, 'type' => 'number'],
            ['label' => 'درصد اشغال کل', 'value' => $capTotal ? self::pct($stuTotal, $capTotal) : null, 'type' => 'percent'],
        ]);
    }

    // ---------- مالی ----------

    public static function financeMonthly(array $f): array
    {
        [$from, $to] = self::period($f, 180);

        $pay = DB::table('payments')->where('school_id', self::sid())->where('status', 'completed')->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)
            ->selectRaw('DATE(paid_at) as d, SUM(amount) as a')->groupBy(DB::raw('DATE(paid_at)'))->get();
        $exp = DB::table('expenses')->where('school_id', self::sid())->whereBetween('spent_on', [$from, $to])
            ->selectRaw('spent_on as d, SUM(amount) as a')->groupBy('spent_on')->get();

        $by = [];
        foreach ($pay as $r) {
            [$jy, $jm] = self::jalaliYm((string) $r->d);
            $k = sprintf('%04d-%02d', $jy, $jm);
            $by[$k]['jy'] = $jy;
            $by[$k]['jm'] = $jm;
            $by[$k]['income'] = ($by[$k]['income'] ?? 0) + (float) $r->a;
        }
        foreach ($exp as $r) {
            [$jy, $jm] = self::jalaliYm((string) $r->d);
            $k = sprintf('%04d-%02d', $jy, $jm);
            $by[$k]['jy'] = $jy;
            $by[$k]['jm'] = $jm;
            $by[$k]['expense'] = ($by[$k]['expense'] ?? 0) + (float) $r->a;
        }
        ksort($by);

        $rows = [];
        $inc = 0.0;
        $exs = 0.0;
        foreach ($by as $v) {
            $i = (float) ($v['income'] ?? 0);
            $e = (float) ($v['expense'] ?? 0);
            $inc += $i;
            $exs += $e;
            $rows[] = ['month' => self::jalaliLabel($v['jy'], $v['jm']), 'income' => round($i), 'expense' => round($e), 'net' => round($i - $e)];
        }

        // مانده شهریه (کل)
        $payable = (float) DB::table('student_fees')->where('school_id', self::sid())->where('status', '!=', 'canceled')->selectRaw('COALESCE(SUM(total_amount - discount_amount), 0) as v')->value('v');
        $paid = (float) DB::table('payments as p')->join('student_fees as sf', 'sf.id', '=', 'p.student_fee_id')->where('p.school_id', self::sid())
            ->where('p.status', 'completed')->where('sf.status', '!=', 'canceled')->selectRaw('COALESCE(SUM(p.amount), 0) as v')->value('v');

        return self::out('درآمد و هزینهٔ ماهانه', [
            self::col('month', 'ماه'), self::col('income', 'دریافتی (ریال)', 'money'), self::col('expense', 'هزینه (ریال)', 'money'), self::col('net', 'خالص (ریال)', 'money'),
        ], $rows, [
            ['label' => 'جمع دریافتی', 'value' => round($inc), 'type' => 'money'],
            ['label' => 'جمع هزینه', 'value' => round($exs), 'type' => 'money'],
            ['label' => 'خالص', 'value' => round($inc - $exs), 'type' => 'money'],
            ['label' => 'مانده شهریه (کل)', 'value' => round(max(0, $payable - $paid)), 'type' => 'money'],
            ['label' => 'درصد وصول شهریه', 'value' => self::pct($paid, $payable), 'type' => 'percent'],
        ], $rows ? [
            'type' => 'bar', 'labels' => array_column($rows, 'month'),
            'series' => [['name' => 'دریافتی', 'values' => array_column($rows, 'income')], ['name' => 'هزینه', 'values' => array_column($rows, 'expense')]],
        ] : null);
    }

    public static function financeDebtors(array $f): array
    {
        $cls = self::classroomIds($f);

        $fq = DB::table('student_fees as sf')->join('students as s', 's.id', '=', 'sf.student_id')->where('sf.school_id', self::sid())->where('sf.status', '!=', 'canceled');
        if ($cls !== null) {
            $fq->whereIn('s.current_classroom_id', $cls);
        }
        $payable = $fq->groupBy('s.id', 's.first_name', 's.last_name', 's.student_code', 's.current_classroom_id')
            ->selectRaw('s.id, s.first_name, s.last_name, s.student_code, s.current_classroom_id as cid, SUM(sf.total_amount - sf.discount_amount) as payable')->get();

        $paid = DB::table('payments as p')->join('student_fees as sf', 'sf.id', '=', 'p.student_fee_id')->where('p.school_id', self::sid())
            ->where('p.status', 'completed')->where('sf.status', '!=', 'canceled')->whereIn('p.student_id', $payable->pluck('id')->all() ?: [0])
            ->selectRaw('p.student_id, SUM(p.amount) as v')->groupBy('p.student_id')->pluck('v', 'student_id');

        $classes = self::names('classrooms');
        $rows = [];
        $sum = 0.0;
        foreach ($payable as $r) {
            $bal = (float) $r->payable - (float) ($paid[$r->id] ?? 0);
            if ($bal <= 0) {
                continue;
            }
            $sum += $bal;
            $rows[] = ['student' => trim($r->first_name.' '.$r->last_name), 'code' => $r->student_code, 'classroom' => $classes[$r->cid] ?? '—', 'payable' => round((float) $r->payable), 'paid' => round((float) ($paid[$r->id] ?? 0)), 'balance' => round($bal)];
        }
        usort($rows, fn ($a, $b) => $b['balance'] <=> $a['balance']);
        $rows = array_slice($rows, 0, self::maxRows());

        return self::out('بدهکاران شهریه', [
            self::col('student', 'دانش‌آموز'), self::col('code', 'کد'), self::col('classroom', 'کلاس'),
            self::col('payable', 'قابل پرداخت (ریال)', 'money'), self::col('paid', 'پرداخت‌شده (ریال)', 'money'), self::col('balance', 'مانده (ریال)', 'money'),
        ], $rows, [
            ['label' => 'تعداد بدهکاران', 'value' => count($rows), 'type' => 'number'],
            ['label' => 'جمع مانده', 'value' => round($sum), 'type' => 'money'],
        ]);
    }

    public static function payrollSummary(array $f): array
    {
        $now = Carbon::today();
        [$cy] = self::jalaliYm($now->toDateString());
        $year = (int) ($f['jalali_year'] ?? $cy);
        $month = ! empty($f['jalali_month']) ? (int) $f['jalali_month'] : null;

        $base = DB::table('payslips as p')->where('p.school_id', self::sid())->where('p.jalali_year', $year)->whereIn('p.status', ['final', 'paid']);

        if ($month) {
            $data = (clone $base)->join('staff as st', 'st.id', '=', 'p.staff_id')->where('p.jalali_month', $month)->orderBy('st.last_name')->limit(self::maxRows())
                ->get(['st.first_name', 'st.last_name', 'p.pay_type', 'p.worked_hours', 'p.overtime_hours', 'p.gross', 'p.deductions_total', 'p.net', 'p.status']);
            $rows = $data->map(fn ($r) => [
                'staff' => trim($r->first_name.' '.$r->last_name), 'pay_type' => $r->pay_type === 'monthly' ? 'ماهانه' : ($r->pay_type === 'hourly' ? 'ساعتی' : $r->pay_type),
                'worked_hours' => (float) $r->worked_hours, 'overtime_hours' => (float) $r->overtime_hours, 'gross' => (int) $r->gross, 'deductions' => (int) $r->deductions_total,
                'net' => (int) $r->net, 'status' => $r->status === 'paid' ? 'پرداخت‌شده' : 'نهایی',
            ])->all();

            return self::out('حقوق و کارکرد — '.self::MONTHS[$month - 1].' '.$year, [
                self::col('staff', 'کارمند'), self::col('pay_type', 'نوع قرارداد'), self::col('worked_hours', 'ساعت کارکرد', 'number'), self::col('overtime_hours', 'اضافه‌کار (ساعت)', 'number'),
                self::col('gross', 'ناخالص (ریال)', 'money'), self::col('deductions', 'کسورات (ریال)', 'money'), self::col('net', 'خالص (ریال)', 'money'), self::col('status', 'وضعیت'),
            ], $rows, [
                ['label' => 'تعداد فیش', 'value' => count($rows), 'type' => 'number'],
                ['label' => 'جمع خالص', 'value' => array_sum(array_column($rows, 'net')), 'type' => 'money'],
            ]);
        }

        $data = $base->groupBy('p.jalali_month')->orderBy('p.jalali_month')
            ->selectRaw("p.jalali_month as m, COUNT(*) as n, SUM(p.gross) as gross, SUM(p.deductions_total) as ded, SUM(p.net) as net, SUM(p.worked_hours) as hours, SUM(p.overtime_hours) as ot,
                SUM(CASE WHEN p.status = 'paid' THEN 1 ELSE 0 END) as paid")->get();

        $rows = $data->map(fn ($r) => [
            'month' => self::MONTHS[(int) $r->m - 1].' '.$year, 'staff' => (int) $r->n, 'gross' => (int) $r->gross, 'deductions' => (int) $r->ded, 'net' => (int) $r->net,
            'worked_hours' => round((float) $r->hours, 1), 'overtime_hours' => round((float) $r->ot, 1), 'paid' => (int) $r->paid,
        ])->all();

        return self::out('حقوق و کارکرد کارکنان — سال '.$year, [
            self::col('month', 'ماه'), self::col('staff', 'تعداد فیش', 'number'), self::col('gross', 'ناخالص (ریال)', 'money'), self::col('deductions', 'کسورات (ریال)', 'money'),
            self::col('net', 'خالص (ریال)', 'money'), self::col('worked_hours', 'ساعت کارکرد', 'number'), self::col('overtime_hours', 'اضافه‌کار (ساعت)', 'number'), self::col('paid', 'پرداخت‌شده', 'number'),
        ], $rows, [
            ['label' => 'جمع ناخالص', 'value' => array_sum(array_column($rows, 'gross')), 'type' => 'money'],
            ['label' => 'جمع خالص', 'value' => array_sum(array_column($rows, 'net')), 'type' => 'money'],
        ], $rows ? ['type' => 'bar', 'labels' => array_column($rows, 'month'), 'series' => [['name' => 'خالص پرداختی', 'values' => array_column($rows, 'net')]]] : null);
    }

    // ---------- فعالیت کاربران ----------

    public static function userActivity(array $f): array
    {
        [$from, $to] = self::period($f);

        $logs = DB::table('audit_logs')->where('school_id', self::sid())->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)
            ->selectRaw('user_id, COUNT(*) as events, COUNT(DISTINCT DATE(created_at)) as days, MAX(created_at) as last_event')->groupBy('user_id')->get()->keyBy('user_id');

        $users = DB::table('users')->where('school_id', self::sid())->where('is_active', true)->orderBy('name')->limit(self::maxRows())->get(['id', 'name', 'username', 'mobile']);

        $tokens = DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)->whereIn('tokenable_id', $users->pluck('id')->all() ?: [0])
            ->selectRaw('tokenable_id, MAX(last_used_at) as last')->groupBy('tokenable_id')->pluck('last', 'tokenable_id');

        $rows = $users->map(function ($u) use ($logs, $tokens) {
            $l = $logs->get($u->id);

            return [
                'user' => $u->name, 'username' => $u->username, 'events' => (int) ($l->events ?? 0), 'active_days' => (int) ($l->days ?? 0),
                'last_event' => $l?->last_event ? Carbon::parse($l->last_event)->toDateString() : null,
                'last_seen' => ! empty($tokens[$u->id]) ? Carbon::parse($tokens[$u->id])->toDateString() : null,
            ];
        })->sortByDesc('events')->values()->all();

        return self::out('فعالیت کاربران سامانه', [
            self::col('user', 'کاربر'), self::col('username', 'نام کاربری'), self::col('events', 'رویداد ثبت‌شده', 'number'), self::col('active_days', 'روز فعال', 'number'),
            self::col('last_event', 'آخرین رویداد', 'date'), self::col('last_seen', 'آخرین استفاده از سامانه', 'date'),
        ], $rows, [
            ['label' => 'کاربران فعال در بازه', 'value' => count(array_filter($rows, fn ($r) => $r['events'] > 0)), 'type' => 'number'],
            ['label' => 'کاربران بدون فعالیت', 'value' => count(array_filter($rows, fn ($r) => $r['events'] === 0)), 'type' => 'number'],
        ]);
    }
}
