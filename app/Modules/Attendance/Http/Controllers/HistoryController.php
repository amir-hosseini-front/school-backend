<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** سابقه حضور و غیاب یک دانش‌آموز (برای تب «حضور و غیاب» پرونده) */
class HistoryController extends Controller
{
    public function student(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        abort_unless(AttendanceAccess::canAccessStudent($student), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $data['from'] ?? now()->subDays(90)->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        $records = DailyAttendance::where('student_id', $student->id)
            ->whereBetween('attendance_date', [$from, $to])
            ->orderByDesc('attendance_date')->limit(400)->get();

        $days = $records->count();
        $present = $records->where('status', 'present')->count();
        $late = $records->where('status', 'late')->count();

        return response()->json([
            'summary' => [
                'days' => $days,
                'present' => $present,
                'late' => $late,
                'excused' => $records->where('status', 'excused')->count(),
                'unexcused' => $records->where('status', 'unexcused')->count(),
                'early_leave' => $records->where('early_leave', true)->count(),
                'percent' => $days ? round(($present + $late) / $days * 100, 1) : null,
            ],
            'records' => $records,
            'requests' => AbsenceRequest::where('student_id', $student->id)->orderByDesc('from_date')->limit(50)->get(),
        ]);
    }
}
