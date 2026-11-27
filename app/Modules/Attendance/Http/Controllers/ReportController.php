<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /** عبارت‌های جمع‌زنی مستقل از نوع دیتابیس */
    private const COUNTS = "COUNT(*) as days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
        SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused,
        SUM(CASE WHEN status = 'unexcused' THEN 1 ELSE 0 END) as unexcused,
        SUM(CASE WHEN early_leave THEN 1 ELSE 0 END) as early_leave";

    /** گزارش حضور هر دانش‌آموز و درصد حضور */
    public function students(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $students = $this->studentScope($request);

        $stats = DailyAttendance::query()
            ->whereIn('student_id', (clone $students)->select('id'))
            ->whereBetween('attendance_date', [$from, $to])
            ->selectRaw('student_id, '.self::COUNTS)
            ->groupBy('student_id')
            ->get()->keyBy('student_id');

        $people = Student::whereIn('id', $stats->keys())->with('classroom:id,name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'current_classroom_id'])->keyBy('id');

        $rows = $stats->map(fn ($s) => $this->row($s) + [
            'student_id' => $s->student_id,
            'name' => $people[$s->student_id]->full_name ?? '—',
            'student_code' => $people[$s->student_id]->student_code ?? null,
            'classroom' => $people[$s->student_id]->classroom?->name,
        ])->sortBy('percent')->take(500)->values();

        return response()->json(['from' => $from, 'to' => $to, 'data' => $rows]);
    }

    /** گزارش حضور به‌تفکیک کلاس */
    public function classes(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $query = DailyAttendance::query()
            ->where('subject_type', 'student')->whereNotNull('classroom_id')
            ->whereBetween('attendance_date', [$from, $to]);

        $ids = AttendanceAccess::classroomIds();
        if ($ids !== null) {
            $query->whereIn('classroom_id', $ids);
        }

        $stats = $query->selectRaw('classroom_id, '.self::COUNTS)->groupBy('classroom_id')->get();
        $names = Classroom::whereIn('id', $stats->pluck('classroom_id'))->pluck('name', 'id');

        $rows = $stats->map(fn ($s) => $this->row($s) + ['classroom_id' => $s->classroom_id, 'name' => $names[$s->classroom_id] ?? '—'])
            ->sortBy('name')->values();

        return response()->json(['from' => $from, 'to' => $to, 'data' => $rows]);
    }

    /** گزارش حضور کارکنان (مدیریت) */
    public function staff(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $stats = DailyAttendance::query()
            ->where('subject_type', 'staff')
            ->whereBetween('attendance_date', [$from, $to])
            ->selectRaw('staff_id, SUM(COALESCE(late_minutes, 0)) as late_minutes, '.self::COUNTS)
            ->groupBy('staff_id')->get();

        $people = Staff::whereIn('id', $stats->pluck('staff_id'))->get(['id', 'first_name', 'last_name', 'personnel_code'])->keyBy('id');

        $rows = $stats->map(fn ($s) => $this->row($s) + [
            'staff_id' => $s->staff_id,
            'name' => $people[$s->staff_id]->full_name ?? '—',
            'personnel_code' => $people[$s->staff_id]->personnel_code ?? null,
            'late_minutes' => (int) $s->late_minutes,
        ])->sortBy('name')->values();

        return response()->json(['from' => $from, 'to' => $to, 'data' => $rows]);
    }

    /** حضور در زنگ‌های درس (از دفتر کلاسی) به‌تفکیک درس یا معلم */
    public function periods(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $by = $request->query('by') === 'staff' ? 'staff_id' : 'subject_id';

        $query = DB::table('class_session_attendances as a')
            ->join('class_sessions as s', 's.id', '=', 'a.session_id')
            ->where('s.school_id', SchoolContext::id())
            ->where('s.status', 'held')
            ->whereBetween('s.session_date', [$from, $to]);

        if (! AttendanceAccess::isManager()) {
            $query->where('s.staff_id', AttendanceAccess::staffId() ?? 0);
        }
        if ($request->filled('classroom_id')) {
            $query->where('s.classroom_id', (int) $request->query('classroom_id'));
        }

        $stats = $query->selectRaw("s.{$by} as key_id, COUNT(*) as total,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused")
            ->groupBy("s.{$by}")->get();

        $names = $by === 'subject_id'
            ? Subject::whereIn('id', $stats->pluck('key_id'))->pluck('name', 'id')
            : Staff::whereIn('id', $stats->pluck('key_id'))->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($s) => [$s->id => $s->full_name]);

        $rows = $stats->map(fn ($s) => [
            'key_id' => $s->key_id,
            'name' => $names[$s->key_id] ?? '—',
            'total' => (int) $s->total,
            'present' => (int) $s->present,
            'late' => (int) $s->late,
            'absent' => (int) $s->absent,
            'excused' => (int) $s->excused,
            'percent' => $s->total ? round(($s->present + $s->late) / $s->total * 100, 1) : null,
        ])->sortBy('name')->values();

        return response()->json(['from' => $from, 'to' => $to, 'by' => $by === 'staff_id' ? 'staff' : 'subject', 'data' => $rows]);
    }

    /** هشدار غیبت‌های متوالی یا پرتکرار و دانش‌آموزان پرخطر */
    public function alerts(Request $request): JsonResponse
    {
        $p = $request->validate([
            'consecutive' => ['nullable', 'integer', 'min:1', 'max:30'],
            'unexcused' => ['nullable', 'integer', 'min:1', 'max:100'],
            'late' => ['nullable', 'integer', 'min:1', 'max:100'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'classroom_id' => ['nullable', 'integer'],
        ]);
        $consecutive = (int) ($p['consecutive'] ?? 3);
        $unexcused = (int) ($p['unexcused'] ?? 5);
        $late = (int) ($p['late'] ?? 5);
        $days = (int) ($p['days'] ?? 30);

        $records = DailyAttendance::query()
            ->whereIn('student_id', $this->studentScope($request)->select('id'))
            ->whereDate('attendance_date', '>=', now()->subDays($days)->toDateString())
            ->orderBy('student_id')->orderByDesc('attendance_date')
            ->get(['student_id', 'attendance_date', 'status']);

        $flagged = [];
        foreach ($records->groupBy('student_id') as $studentId => $list) {
            $run = 0;
            foreach ($list as $r) {
                if (in_array($r->status, ['excused', 'unexcused'], true)) {
                    $run++;
                } else {
                    break;
                }
            }
            $uc = $list->where('status', 'unexcused')->count();
            $lc = $list->where('status', 'late')->count();

            $reasons = [];
            if ($run >= $consecutive) $reasons[] = 'consecutive';
            if ($uc >= $unexcused) $reasons[] = 'unexcused';
            if ($lc >= $late) $reasons[] = 'late';

            if ($reasons) {
                $flagged[$studentId] = [
                    'student_id' => $studentId,
                    'consecutive' => $run,
                    'unexcused' => $uc,
                    'late' => $lc,
                    'absent_total' => $list->whereIn('status', ['excused', 'unexcused'])->count(),
                    'last_date' => $list->first()->attendance_date->format('Y-m-d'),
                    'reasons' => $reasons,
                ];
            }
        }

        $people = Student::whereIn('id', array_keys($flagged))->with('classroom:id,name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'current_classroom_id'])->keyBy('id');

        $rows = collect($flagged)->map(fn ($f) => $f + [
            'name' => $people[$f['student_id']]->full_name ?? '—',
            'classroom' => $people[$f['student_id']]->classroom?->name,
        ])->sortByDesc(fn ($f) => $f['consecutive'] * 100 + $f['unexcused'])->values();

        return response()->json([
            'params' => ['consecutive' => $consecutive, 'unexcused' => $unexcused, 'late' => $late, 'days' => $days],
            'data' => $rows,
        ]);
    }

    // ---------- ابزارها ----------

    /** @return array{0:string,1:string} */
    private function range(Request $request): array
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'classroom_id' => ['nullable', 'integer'], 'grade_id' => ['nullable', 'integer']]);

        return [$d['from'] ?? now()->subDays(30)->toDateString(), $d['to'] ?? now()->toDateString()];
    }

    private function studentScope(Request $request)
    {
        $query = Student::query();

        if ($request->filled('classroom_id')) {
            $query->where('current_classroom_id', (int) $request->query('classroom_id'));
        }
        if ($request->filled('grade_id')) {
            $query->where('current_grade_id', (int) $request->query('grade_id'));
        }

        $ids = AttendanceAccess::classroomIds();
        if ($ids !== null) {
            $query->whereIn('current_classroom_id', $ids);
        }

        return $query;
    }

    private function row($s): array
    {
        $days = (int) $s->days;
        $present = (int) $s->present;
        $late = (int) $s->late;

        return [
            'days' => $days,
            'present' => $present,
            'late' => $late,
            'excused' => (int) $s->excused,
            'unexcused' => (int) $s->unexcused,
            'early_leave' => (int) $s->early_leave,
            'percent' => $days ? round(($present + $late) / $days * 100, 1) : null,
        ];
    }
}
