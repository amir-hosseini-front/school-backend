<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Attendance\Support\AttendanceNotifier;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** برگه حضور و غیاب روزانه یک کلاس؛ ثبت دسته‌جمعی با چند لمس */
class StudentSheetController extends Controller
{
    /** کلاس‌های اصلی قابل دسترس برای کاربر جاری (معلم: فقط کلاس‌های خودش) */
    public function classrooms(): JsonResponse
    {
        $ids = AttendanceAccess::classroomIds();

        $classrooms = Classroom::where('type', 'main')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with(['grade:id,name', 'academicYear:id,title,is_current'])
            ->orderBy('name')
            ->get(['id', 'name', 'grade_id', 'academic_year_id']);

        return response()->json(['data' => $classrooms]);
    }

    public function show(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        $data = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'date' => ['required', 'date'],
        ]);

        $classroom = $this->classroom((int) $data['classroom_id']);
        $students = Student::inClassroom($classroom->id)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);

        $ids = $students->pluck('id');
        $records = DailyAttendance::where('attendance_date', $data['date'])->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $requests = AbsenceRequest::whereIn('student_id', $ids)
            ->whereDate('from_date', '<=', $data['date'])->whereDate('to_date', '>=', $data['date'])
            ->get()->keyBy('student_id');

        return response()->json([
            'classroom' => ['id' => $classroom->id, 'name' => $classroom->name],
            'date' => $data['date'],
            'taken' => $records->isNotEmpty(),
            'rows' => $students->map(fn ($s) => [
                'student' => $s,
                'record' => ($r = $records->get($s->id)) ? $r->only(['status', 'arrival_time', 'departure_time', 'late_minutes', 'early_leave', 'reason', 'id']) : null,
                'request' => ($q = $requests->get($s->id)) ? ['id' => $q->id, 'reason' => $q->reason] : null,
            ])->values(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        abort_unless($school, 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $school)],
            'rows.*.status' => ['required', Rule::in(DailyAttendance::STATUSES)],
            'rows.*.arrival_time' => $time,
            'rows.*.departure_time' => $time,
            'rows.*.late_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'rows.*.early_leave' => ['boolean'],
            'rows.*.reason' => ['nullable', 'string', 'max:500'],
        ]);

        $classroom = $this->classroom((int) $data['classroom_id']);
        $rows = collect($data['rows'])->keyBy('student_id');

        $valid = Student::whereIn('id', $rows->keys())->inClassroom($classroom->id)->get()->keyBy('id');
        if ($valid->count() !== $rows->count()) {
            throw ValidationException::withMessages(['rows' => ['فهرست شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
        }

        $notifications = 0;

        DB::transaction(function () use ($rows, $valid, $classroom, $data, &$notifications) {
            foreach ($rows as $studentId => $row) {
                $record = DailyAttendance::where('student_id', $studentId)->where('attendance_date', $data['date'])->first();
                $previous = $record ? ['status' => $record->status, 'early_leave' => (bool) $record->early_leave] : null;

                $record ??= new DailyAttendance;
                $record->fill([
                    'status' => $row['status'],
                    'arrival_time' => $row['arrival_time'] ?? null,
                    'departure_time' => $row['departure_time'] ?? null,
                    'late_minutes' => $row['status'] === 'late' ? ($row['late_minutes'] ?? null) : null,
                    'early_leave' => (bool) ($row['early_leave'] ?? false),
                    'reason' => $row['reason'] ?? null,
                ]);

                if (! $record->exists) {
                    $record->forceFill(['subject_type' => 'student', 'student_id' => $studentId, 'attendance_date' => $data['date'], 'created_by' => Auth::id()]);
                }
                $record->forceFill(['classroom_id' => $classroom->id, 'updated_by' => Auth::id()])->save();

                $notifications += AttendanceNotifier::forStudent($valid[$studentId], $record, $previous);
            }
        });

        return response()->json(['saved' => $rows->count(), 'notifications' => $notifications]);
    }

    private function classroom(int $id): Classroom
    {
        $classroom = Classroom::findOrFail($id);
        abort_unless(AttendanceAccess::canAccessClassroom($classroom->id), 403, 'این کلاس به شما تخصیص داده نشده است.');
        abort_unless($classroom->type === 'main', 422, 'برای کلاس‌های فوق‌برنامه و جبرانی، حضور را از «دفتر کلاسی» ثبت کنید.');

        return $classroom;
    }
}
