<?php

namespace App\Modules\Reports\Support\Concerns;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** گزارش‌های آموزشی: حضور و غیاب، نمرات، ریسک، تکالیف و آزمون‌ها */
trait AcademicReports
{
    // ---------- حضور و غیاب ----------

    public static function attendanceDaily(array $f): array
    {
        [$from, $to] = self::period($f);
        $cls = self::classroomIds($f);

        $q = DB::table('daily_attendances')->where('school_id', self::sid())->where('subject_type', 'student')->whereBetween('attendance_date', [$from, $to]);
        if ($cls !== null) {
            $q->whereIn('classroom_id', $cls);
        }

        $data = $q->selectRaw("attendance_date as d, COUNT(*) as total,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused,
            SUM(CASE WHEN status = 'unexcused' THEN 1 ELSE 0 END) as unexcused")
            ->groupBy('attendance_date')->orderBy('attendance_date')->limit(self::maxRows())->get();

        $rows = [];
        $tot = ['total' => 0, 'attended' => 0, 'excused' => 0, 'unexcused' => 0, 'late' => 0];
        foreach ($data as $r) {
            $attended = (int) $r->present + (int) $r->late;
            $rows[] = [
                'date' => Carbon::parse($r->d)->toDateString(), 'total' => (int) $r->total, 'present' => (int) $r->present, 'late' => (int) $r->late,
                'excused' => (int) $r->excused, 'unexcused' => (int) $r->unexcused, 'rate' => self::pct($attended, $r->total),
            ];
            $tot['total'] += (int) $r->total;
            $tot['attended'] += $attended;
            $tot['excused'] += (int) $r->excused;
            $tot['unexcused'] += (int) $r->unexcused;
            $tot['late'] += (int) $r->late;
        }

        return self::out('آمار حضور و غیاب روزانه', [
            self::col('date', 'تاریخ', 'date'), self::col('total', 'ثبت‌شده', 'number'), self::col('present', 'حاضر', 'number'), self::col('late', 'تأخیر', 'number'),
            self::col('excused', 'غایب موجه', 'number'), self::col('unexcused', 'غایب غیرموجه', 'number'), self::col('rate', 'درصد حضور', 'percent'),
        ], $rows, [
            ['label' => 'درصد حضور در بازه', 'value' => self::pct($tot['attended'], $tot['total']), 'type' => 'percent'],
            ['label' => 'غیبت موجه', 'value' => $tot['excused'], 'type' => 'number'],
            ['label' => 'غیبت غیرموجه', 'value' => $tot['unexcused'], 'type' => 'number'],
            ['label' => 'تأخیر', 'value' => $tot['late'], 'type' => 'number'],
        ], [
            'type' => 'line', 'max' => 100, 'labels' => array_column($rows, 'date'), 'series' => [['name' => 'درصد حضور', 'values' => array_column($rows, 'rate')]],
        ]);
    }

    public static function frequentAbsentees(array $f): array
    {
        [$from, $to] = self::period($f);
        $cls = self::classroomIds($f);
        $min = max(1, (int) ($f['min_absences'] ?? 3));

        $q = DB::table('daily_attendances as a')->join('students as s', 's.id', '=', 'a.student_id')
            ->where('a.school_id', self::sid())->where('a.subject_type', 'student')->whereBetween('a.attendance_date', [$from, $to]);
        if ($cls !== null) {
            $q->whereIn('s.current_classroom_id', $cls);
        }

        $data = $q->groupBy('s.id', 's.first_name', 's.last_name', 's.student_code', 's.current_classroom_id')
            ->selectRaw("s.id, s.first_name, s.last_name, s.student_code, s.current_classroom_id as cid,
                SUM(CASE WHEN a.status IN ('excused','unexcused') THEN 1 ELSE 0 END) as absences,
                SUM(CASE WHEN a.status = 'unexcused' THEN 1 ELSE 0 END) as unexcused,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                MAX(CASE WHEN a.status IN ('excused','unexcused') THEN a.attendance_date END) as last_absence")
            ->havingRaw('absences >= ?', [$min])->orderByDesc('absences')->limit(self::maxRows())->get();

        $classes = self::names('classrooms');
        $rows = $data->map(fn ($r) => [
            'student' => trim($r->first_name.' '.$r->last_name), 'code' => $r->student_code, 'classroom' => $classes[$r->cid] ?? '—',
            'absences' => (int) $r->absences, 'unexcused' => (int) $r->unexcused, 'late' => (int) $r->late,
            'last_absence' => $r->last_absence ? Carbon::parse($r->last_absence)->toDateString() : null,
        ])->all();

        return self::out('غیبت‌های پرتکرار', [
            self::col('student', 'دانش‌آموز'), self::col('code', 'کد'), self::col('classroom', 'کلاس'), self::col('absences', 'کل غیبت', 'number'),
            self::col('unexcused', 'غیرموجه', 'number'), self::col('late', 'تأخیر', 'number'), self::col('last_absence', 'آخرین غیبت', 'date'),
        ], $rows, [
            ['label' => 'تعداد دانش‌آموزان', 'value' => count($rows), 'type' => 'number'],
            ['label' => 'حداقل غیبت', 'value' => $min, 'type' => 'number'],
        ]);
    }

    // ---------- نمرات ----------

    public static function scoreQuery(array $f, bool $dated = true)
    {
        $q = DB::table('exam_scores as s')->join('exams as e', 'e.id', '=', 's.exam_id')
            ->where('e.school_id', self::sid())->where('e.status', 'approved')->where('s.status', 'scored')->whereNotNull('s.score')->where('e.max_score', '>', 0);

        if ($dated) {
            [$from, $to] = self::period($f, 90);
            $q->whereBetween('e.exam_date', [$from, $to]);
        }
        if (($cls = self::classroomIds($f)) !== null) {
            $q->whereIn('e.classroom_id', $cls);
        }
        if (! empty($f['subject_id'])) {
            $q->where('e.subject_id', (int) $f['subject_id']);
        }
        if (! empty($f['staff_id'])) {
            $q->where('e.staff_id', (int) $f['staff_id']);
        }

        return $q;
    }

    public static function gradeAverages(array $f): array
    {
        $norm = self::NORM;
        $data = self::scoreQuery($f)->groupBy('e.classroom_id', 'e.subject_id')
            ->selectRaw("e.classroom_id as cid, e.subject_id as subj, COUNT(DISTINCT e.id) as exams, COUNT(DISTINCT s.student_id) as students,
                SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as avg_score,
                SUM(CASE WHEN $norm >= 10 THEN 1 ELSE 0 END) * 100.0 / COUNT(*) as pass_rate,
                MIN($norm) as min_score, MAX($norm) as max_score")
            ->orderBy('e.classroom_id')->limit(self::maxRows())->get();

        $classes = self::names('classrooms');
        $subjects = self::names('subjects');
        $rows = $data->map(fn ($r) => [
            'classroom' => $classes[$r->cid] ?? '—', 'subject' => $subjects[$r->subj] ?? '—', 'exams' => (int) $r->exams, 'students' => (int) $r->students,
            'average' => round((float) $r->avg_score, 2), 'pass_rate' => round((float) $r->pass_rate, 1), 'min' => round((float) $r->min_score, 2), 'max' => round((float) $r->max_score, 2),
        ])->all();

        $overall = self::scoreQuery($f)->selectRaw("SUM($norm * COALESCE(e.weight, 1)) / NULLIF(SUM(COALESCE(e.weight, 1)), 0) as a, SUM(CASE WHEN $norm >= 10 THEN 1 ELSE 0 END) * 100.0 / COUNT(*) as p, COUNT(*) as n")->first();

        return self::out('میانگین نمرات کلاس و درس', [
            self::col('classroom', 'کلاس'), self::col('subject', 'درس'), self::col('exams', 'تعداد آزمون', 'number'), self::col('students', 'دانش‌آموز', 'number'),
            self::col('average', 'میانگین (از ۲۰)', 'number'), self::col('pass_rate', 'درصد قبولی', 'percent'), self::col('min', 'کمترین', 'number'), self::col('max', 'بیشترین', 'number'),
        ], $rows, [
            ['label' => 'میانگین کل (از ۲۰)', 'value' => $overall?->a !== null ? round((float) $overall->a, 2) : null, 'type' => 'number'],
            ['label' => 'درصد قبولی کل', 'value' => $overall?->p !== null ? round((float) $overall->p, 1) : null, 'type' => 'percent'],
            ['label' => 'تعداد نمره‌ها', 'value' => (int) ($overall->n ?? 0), 'type' => 'number'],
        ]);
    }

    public static function gradeTrend(array $f): array
    {
        $norm = self::NORM;
        $data = self::scoreQuery($f)->groupBy('e.exam_date')
            ->selectRaw("e.exam_date as d, SUM($norm * COALESCE(e.weight, 1)) as num, SUM(COALESCE(e.weight, 1)) as w, COUNT(DISTINCT e.id) as exams, COUNT(*) as n")
            ->orderBy('e.exam_date')->get();

        $by = [];
        foreach ($data as $r) {
            [$jy, $jm] = self::jalaliYm((string) $r->d);
            $k = sprintf('%04d-%02d', $jy, $jm);
            $by[$k]['jy'] = $jy;
            $by[$k]['jm'] = $jm;
            $by[$k]['num'] = ($by[$k]['num'] ?? 0) + (float) $r->num;
            $by[$k]['w'] = ($by[$k]['w'] ?? 0) + (float) $r->w;
            $by[$k]['exams'] = ($by[$k]['exams'] ?? 0) + (int) $r->exams;
            $by[$k]['n'] = ($by[$k]['n'] ?? 0) + (int) $r->n;
        }
        ksort($by);

        $rows = [];
        $prev = null;
        foreach ($by as $v) {
            $avg = $v['w'] > 0 ? round($v['num'] / $v['w'], 2) : null;
            $rows[] = ['month' => self::jalaliLabel($v['jy'], $v['jm']), 'exams' => $v['exams'], 'scores' => $v['n'], 'average' => $avg, 'change' => ($avg !== null && $prev !== null) ? round($avg - $prev, 2) : null];
            $prev = $avg ?? $prev;
        }

        return self::out('روند پیشرفت تحصیلی', [
            self::col('month', 'ماه'), self::col('exams', 'آزمون', 'number'), self::col('scores', 'نمره', 'number'), self::col('average', 'میانگین (از ۲۰)', 'number'), self::col('change', 'تغییر نسبت به ماه قبل', 'number'),
        ], $rows, [], [
            'type' => 'line', 'max' => 20, 'labels' => array_column($rows, 'month'), 'series' => [['name' => 'میانگین نمرات', 'values' => array_column($rows, 'average')]],
        ]);
    }

    // ---------- ریسک افت تحصیلی ----------

    private static function riskCfg(string $k): float
    {
        return (float) config('behavior.risk.'.$k, config('reports.risk_defaults.'.$k));
    }

    public static function atRiskStudents(array $f): array
    {
        $days = max(7, min(180, (int) ($f['window_days'] ?? config('behavior.risk.window_days', 30))));
        $from = Carbon::today()->subDays($days)->toDateString();
        $cls = self::classroomIds($f);

        $sq = DB::table('students')->where('school_id', self::sid())->where('status', 'active');
        if ($cls !== null) {
            $sq->whereIn('current_classroom_id', $cls);
        }
        $students = $sq->orderBy('last_name')->limit(self::maxRows())->get(['id', 'first_name', 'last_name', 'student_code', 'current_classroom_id']);
        $ids = $students->pluck('id')->map(fn ($v) => (int) $v)->all();
        if (! $ids) {
            return self::risk([], $days);
        }

        $att = DB::table('daily_attendances')->where('school_id', self::sid())->where('subject_type', 'student')->whereIn('student_id', $ids)->whereDate('attendance_date', '>=', $from)
            ->selectRaw("student_id, SUM(CASE WHEN status = 'unexcused' THEN 1 ELSE 0 END) as unexcused, SUM(CASE WHEN status IN ('excused','unexcused') THEN 1 ELSE 0 END) as absences")
            ->groupBy('student_id')->get()->keyBy('student_id');

        $beh = collect();
        if (Schema::hasTable('behavior_records')) {
            $beh = DB::table('behavior_records')->where('school_id', self::sid())->whereIn('student_id', $ids)->whereDate('occurred_on', '>=', $from)
                ->selectRaw("student_id, SUM(CASE WHEN kind IN ('warning','violation') THEN 1 ELSE 0 END) as warnings")->groupBy('student_id')->get()->keyBy('student_id');
        }

        // میانگین ۶ نمرهٔ اخیر در برابر ۶ نمرهٔ قبل (مقیاس ۲۰)
        $norm = self::NORM;
        $scoreRows = DB::table('exam_scores as s')->join('exams as e', 'e.id', '=', 's.exam_id')->where('e.school_id', self::sid())->where('e.status', 'approved')
            ->whereNotNull('s.score')->where('e.max_score', '>', 0)->whereIn('s.student_id', $ids)->orderByDesc('e.exam_date')->orderByDesc('s.id')
            ->selectRaw("s.student_id, $norm as n")->get()->groupBy('student_id');

        $overdue = self::overdueHomeworkByStudent($students);

        $rows = [];
        foreach ($students as $st) {
            $a = $att->get($st->id);
            $unexcused = (int) ($a->unexcused ?? 0);
            $absences = (int) ($a->absences ?? 0);
            $warnings = (int) ($beh->get($st->id)->warnings ?? 0);
            $norms = ($scoreRows->get($st->id) ?? collect())->take(12)->pluck('n')->map(fn ($v) => (float) $v)->values();
            $recent = $norms->count() >= 2 ? round($norms->take(6)->avg(), 2) : null;
            $prevAvg = $norms->count() > 6 ? round($norms->slice(6)->avg(), 2) : null;
            $drop = ($recent !== null && $prevAvg !== null) ? round(max(0, $prevAvg - $recent), 2) : null;
            $over = (int) ($overdue[$st->id] ?? 0);

            $reasons = [];
            $score = 0;
            if ($unexcused >= self::riskCfg('unexcused_high')) { $reasons[] = 'غیبت غیرموجه'; $score += 3; }
            if ($absences >= self::riskCfg('absences_medium')) { $reasons[] = 'غیبت مکرر'; $score += 1; }
            if ($warnings >= self::riskCfg('warnings_high')) { $reasons[] = 'تذکر/تخلف مکرر'; $score += 3; }
            if ($drop !== null && $drop >= self::riskCfg('grade_drop_medium')) { $reasons[] = 'افت نمرات'; $score += 3; }
            if ($over >= self::riskCfg('overdue_medium')) { $reasons[] = 'تکالیف عقب‌افتاده'; $score += 1; }

            $level = $score >= 3 ? 'high' : ($score >= 1 ? 'medium' : 'low');
            if ($level === 'low') {
                continue;
            }
            if (! empty($f['level']) && $f['level'] !== $level) {
                continue;
            }

            $rows[] = [
                'student' => trim($st->first_name.' '.$st->last_name), 'code' => $st->student_code, 'cid' => $st->current_classroom_id,
                'level' => $level === 'high' ? 'پرخطر' : 'متوسط', 'score' => $score, 'reasons' => implode('، ', $reasons),
                'absences' => $absences, 'unexcused' => $unexcused, 'grade_recent' => $recent, 'grade_drop' => $drop, 'overdue_homework' => $over, 'warnings' => $warnings,
            ];
        }

        usort($rows, fn ($x, $y) => $y['score'] <=> $x['score']);

        return self::risk($rows, $days);
    }

    private static function risk(array $rows, int $days): array
    {
        $classes = self::names('classrooms');
        foreach ($rows as &$r) {
            $r['classroom'] = $classes[$r['cid']] ?? '—';
            unset($r['cid']);
        }
        unset($r);

        $high = count(array_filter($rows, fn ($r) => $r['level'] === 'پرخطر'));

        return self::out('دانش‌آموزان در معرض افت تحصیلی', [
            self::col('student', 'دانش‌آموز'), self::col('code', 'کد'), self::col('classroom', 'کلاس'), self::col('level', 'سطح ریسک'), self::col('reasons', 'دلایل'),
            self::col('absences', 'غیبت', 'number'), self::col('unexcused', 'غیرموجه', 'number'), self::col('grade_recent', 'میانگین اخیر', 'number'), self::col('grade_drop', 'افت نمره', 'number'),
            self::col('overdue_homework', 'تکلیف عقب‌افتاده', 'number'), self::col('warnings', 'تذکر/تخلف', 'number'),
        ], $rows, [
            ['label' => 'پرخطر', 'value' => $high, 'type' => 'number'],
            ['label' => 'ریسک متوسط', 'value' => count($rows) - $high, 'type' => 'number'],
            ['label' => 'بازهٔ تحلیل (روز)', 'value' => $days, 'type' => 'number'],
        ]);
    }

    /** تکالیف سررسیدگذشتهٔ ۳۰ روز اخیر که دانش‌آموز تحویل نداده @return array<int, int> */
    private static function overdueHomeworkByStudent($students): array
    {
        $hws = DB::table('homeworks')->where('school_id', self::sid())->where('due_at', '<', now())->whereDate('due_at', '>=', Carbon::today()->subDays(30)->toDateString())
            ->get(['id', 'target', 'classroom_id']);
        if ($hws->isEmpty()) {
            return [];
        }

        $hwIds = $hws->pluck('id')->all();
        $custom = DB::table('homework_students')->whereIn('homework_id', $hwIds)->get(['homework_id', 'student_id'])->groupBy('student_id');
        $done = DB::table('homework_submissions')->whereIn('homework_id', $hwIds)->where('status', '!=', 'not_done')->get(['homework_id', 'student_id'])
            ->map(fn ($r) => $r->homework_id.':'.$r->student_id)->flip();
        $byClass = $hws->where('target', 'class')->groupBy('classroom_id');

        $out = [];
        foreach ($students as $st) {
            $audience = collect(($byClass->get($st->current_classroom_id) ?? collect())->pluck('id')->all())
                ->merge(($custom->get($st->id) ?? collect())->pluck('homework_id')->all())->unique();
            $out[$st->id] = $audience->filter(fn ($hid) => ! $done->has($hid.':'.$st->id))->count();
        }

        return $out;
    }

    // ---------- تکالیف ----------

    /**
     * آمار تکالیف سررسیدگذشته.
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function homeworkStats(array $f)
    {
        [$from, $to] = self::period($f);
        $cls = self::classroomIds($f);

        $q = DB::table('homeworks as h')->where('h.school_id', self::sid())->where('h.due_at', '<', now())
            ->whereDate('h.due_at', '>=', $from)->whereDate('h.due_at', '<=', $to);
        if ($cls !== null) {
            $q->whereIn('h.classroom_id', $cls);
        }
        if (! empty($f['subject_id'])) {
            $q->where('h.subject_id', (int) $f['subject_id']);
        }
        if (! empty($f['staff_id'])) {
            $q->where('h.staff_id', (int) $f['staff_id']);
        }

        $hws = $q->orderByDesc('h.due_at')->limit(self::maxRows())->get(['h.id', 'h.title', 'h.classroom_id', 'h.subject_id', 'h.staff_id', 'h.due_at', 'h.target']);
        $ids = $hws->pluck('id')->all();
        if (! $ids) {
            return collect();
        }

        $custom = DB::table('homework_students')->whereIn('homework_id', $ids)->selectRaw('homework_id, COUNT(*) as c')->groupBy('homework_id')->pluck('c', 'homework_id');
        $sizes = DB::table('students')->where('school_id', self::sid())->where('status', 'active')->whereNotNull('current_classroom_id')
            ->selectRaw('current_classroom_id as cid, COUNT(*) as c')->groupBy('current_classroom_id')->pluck('c', 'cid');
        $delivered = DB::table('homework_submissions')->whereIn('homework_id', $ids)->where('status', '!=', 'not_done')
            ->selectRaw('homework_id, COUNT(DISTINCT student_id) as c')->groupBy('homework_id')->pluck('c', 'homework_id');

        return $hws->map(function ($h) use ($custom, $sizes, $delivered) {
            $audience = $h->target === 'class' ? (int) ($sizes[$h->classroom_id] ?? 0) : (int) ($custom[$h->id] ?? 0);
            $done = min($audience, (int) ($delivered[$h->id] ?? 0));

            return ['id' => (int) $h->id, 'title' => $h->title, 'cid' => $h->classroom_id, 'subj' => $h->subject_id, 'staff' => $h->staff_id,
                'due_at' => $h->due_at, 'audience' => $audience, 'delivered' => $done, 'pending' => max(0, $audience - $done)];
        });
    }

    public static function homeworkPending(array $f): array
    {
        $stats = self::homeworkStats($f);
        $classes = self::names('classrooms');
        $subjects = self::names('subjects');
        $staff = self::staffNames();

        $rows = $stats->map(fn ($h) => [
            'title' => $h['title'], 'classroom' => $classes[$h['cid']] ?? '—', 'subject' => $subjects[$h['subj']] ?? '—', 'teacher' => $staff[$h['staff']] ?? '—',
            'due_at' => Carbon::parse($h['due_at'])->toDateString(), 'audience' => $h['audience'], 'delivered' => $h['delivered'], 'pending' => $h['pending'],
            'rate' => self::pct($h['delivered'], $h['audience']),
        ])->all();

        $aud = $stats->sum('audience');
        $del = $stats->sum('delivered');

        return self::out('تکالیف انجام‌نشده', [
            self::col('title', 'تکلیف'), self::col('classroom', 'کلاس'), self::col('subject', 'درس'), self::col('teacher', 'معلم'), self::col('due_at', 'سررسید', 'date'),
            self::col('audience', 'مخاطب', 'number'), self::col('delivered', 'تحویل‌شده', 'number'), self::col('pending', 'انجام‌نشده', 'number'), self::col('rate', 'درصد تحویل', 'percent'),
        ], $rows, [
            ['label' => 'تعداد تکلیف', 'value' => count($rows), 'type' => 'number'],
            ['label' => 'جمع انجام‌نشده', 'value' => $aud - $del, 'type' => 'number'],
            ['label' => 'درصد تحویل کل', 'value' => self::pct($del, $aud), 'type' => 'percent'],
        ]);
    }

    // ---------- آزمون‌ها ----------

    public static function examsRegular(array $f): array
    {
        [$from, $to] = self::period($f, 90);
        $cls = self::classroomIds($f);

        $q = DB::table('exams as e')->where('e.school_id', self::sid())->whereBetween('e.exam_date', [$from, $to]);
        if ($cls !== null) {
            $q->whereIn('e.classroom_id', $cls);
        }
        if (! empty($f['subject_id'])) {
            $q->where('e.subject_id', (int) $f['subject_id']);
        }
        if (! empty($f['staff_id'])) {
            $q->where('e.staff_id', (int) $f['staff_id']);
        }
        $exams = $q->orderByDesc('e.exam_date')->limit(self::maxRows())->get(['e.id', 'e.title', 'e.classroom_id', 'e.subject_id', 'e.staff_id', 'e.exam_date', 'e.status', 'e.max_score']);

        $agg = DB::table('exam_scores as s')->join('exams as e', 'e.id', '=', 's.exam_id')->whereIn('s.exam_id', $exams->pluck('id')->all() ?: [0])
            ->selectRaw("s.exam_id, COUNT(*) as n, SUM(CASE WHEN s.status = 'scored' THEN 1 ELSE 0 END) as scored,
                SUM(CASE WHEN s.status IN ('absent_excused','absent_unexcused') THEN 1 ELSE 0 END) as absent,
                AVG(CASE WHEN s.status = 'scored' AND e.max_score > 0 THEN s.score * 100.0 / e.max_score END) as pct")
            ->groupBy('s.exam_id')->get()->keyBy('exam_id');

        $classes = self::names('classrooms');
        $subjects = self::names('subjects');
        $staff = self::staffNames();
        $labels = ['draft' => 'پیش‌نویس', 'submitted' => 'ارسال‌شده برای تأیید', 'approved' => 'تأییدشده', 'returned' => 'بازگشت‌خورده'];

        $rows = $exams->map(function ($e) use ($agg, $classes, $subjects, $staff, $labels) {
            $a = $agg->get($e->id);

            return [
                'title' => $e->title, 'classroom' => $classes[$e->classroom_id] ?? '—', 'subject' => $subjects[$e->subject_id] ?? '—', 'teacher' => $staff[$e->staff_id] ?? '—',
                'date' => Carbon::parse($e->exam_date)->toDateString(), 'status' => $labels[$e->status] ?? $e->status,
                'entries' => (int) ($a->n ?? 0), 'scored' => (int) ($a->scored ?? 0), 'absent' => (int) ($a->absent ?? 0), 'avg_percent' => $a?->pct !== null ? round((float) $a->pct, 1) : null,
            ];
        })->all();

        $byStatus = $exams->groupBy('status')->map->count();

        return self::out('وضعیت آزمون‌ها و نتایج', [
            self::col('title', 'آزمون'), self::col('classroom', 'کلاس'), self::col('subject', 'درس'), self::col('teacher', 'معلم'), self::col('date', 'تاریخ', 'date'), self::col('status', 'وضعیت'),
            self::col('entries', 'ردیف نمره', 'number'), self::col('scored', 'نمره‌دار', 'number'), self::col('absent', 'غایب', 'number'), self::col('avg_percent', 'میانگین درصد', 'percent'),
        ], $rows, collect($labels)->map(fn ($label, $k) => ['label' => $label, 'value' => (int) ($byStatus[$k] ?? 0), 'type' => 'number'])->values()->all());
    }

    public static function examsOnline(array $f): array
    {
        [$from, $to] = self::period($f, 90);
        $cls = self::classroomIds($f);

        $q = DB::table('online_exams as o')->where('o.school_id', self::sid())->whereDate('o.starts_at', '>=', $from)->whereDate('o.starts_at', '<=', $to);
        if ($cls !== null) {
            $q->whereIn('o.classroom_id', $cls);
        }
        if (! empty($f['subject_id'])) {
            $q->where('o.subject_id', (int) $f['subject_id']);
        }
        if (! empty($f['staff_id'])) {
            $q->where('o.staff_id', (int) $f['staff_id']);
        }
        $exams = $q->orderByDesc('o.starts_at')->limit(self::maxRows())->get(['o.id', 'o.title', 'o.classroom_id', 'o.subject_id', 'o.staff_id', 'o.starts_at', 'o.is_published']);

        $agg = DB::table('online_exam_attempts')->whereIn('exam_id', $exams->pluck('id')->all() ?: [0])
            ->selectRaw("exam_id, COUNT(DISTINCT student_id) as students,
                SUM(CASE WHEN status IN ('submitted','graded') THEN 1 ELSE 0 END) as finished,
                SUM(CASE WHEN pending_manual > 0 THEN 1 ELSE 0 END) as pending_manual,
                AVG(CASE WHEN status IN ('submitted','graded') AND total_points > 0 THEN score * 100.0 / total_points END) as pct")
            ->groupBy('exam_id')->get()->keyBy('exam_id');

        $classes = self::names('classrooms');
        $subjects = self::names('subjects');
        $staff = self::staffNames();

        $rows = $exams->map(function ($o) use ($agg, $classes, $subjects, $staff) {
            $a = $agg->get($o->id);

            return [
                'title' => $o->title, 'classroom' => $classes[$o->classroom_id] ?? '—', 'subject' => $subjects[$o->subject_id] ?? '—', 'teacher' => $staff[$o->staff_id] ?? '—',
                'starts_at' => Carbon::parse($o->starts_at)->toDateString(), 'published' => $o->is_published ? 'منتشرشده' : 'پیش‌نویس',
                'students' => (int) ($a->students ?? 0), 'finished' => (int) ($a->finished ?? 0), 'pending_manual' => (int) ($a->pending_manual ?? 0),
                'avg_percent' => $a?->pct !== null ? round((float) $a->pct, 1) : null,
            ];
        })->all();

        return self::out('آزمون‌های آنلاین', [
            self::col('title', 'آزمون'), self::col('classroom', 'کلاس'), self::col('subject', 'درس'), self::col('teacher', 'معلم'), self::col('starts_at', 'شروع', 'date'), self::col('published', 'وضعیت'),
            self::col('students', 'شرکت‌کننده', 'number'), self::col('finished', 'پاسخ ثبت‌شده', 'number'), self::col('pending_manual', 'منتظر تصحیح', 'number'), self::col('avg_percent', 'میانگین درصد', 'percent'),
        ], $rows, [
            ['label' => 'تعداد آزمون', 'value' => count($rows), 'type' => 'number'],
            ['label' => 'منتظر تصحیح دستی', 'value' => array_sum(array_column($rows, 'pending_manual')), 'type' => 'number'],
        ]);
    }
}
