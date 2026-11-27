<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * درخواست موجه‌کردن غیبت. فعلاً مدرسه از طرف والدین ثبت می‌کند (تماس تلفنی/حضوری)؛
 * تأیید یا رد رسمی توسط مسئول در نسخه بعد اضافه می‌شود (ستون‌های آن آماده است).
 */
class AbsenceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AbsenceRequest::query()->with('student:id,first_name,last_name,student_code,current_classroom_id');

        $classroomIds = AttendanceAccess::classroomIds();
        if ($classroomIds !== null) {
            $query->whereIn('student_id', Student::whereIn('current_classroom_id', $classroomIds)->select('id'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('from_date')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', SchoolContext::id())],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:2000'],
            'channel' => ['nullable', Rule::in(['school', 'phone'])],
        ]);

        abort_unless(AttendanceAccess::canAccessStudent(Student::findOrFail($data['student_id'])), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        $item = new AbsenceRequest($data);
        $item->requested_by = Auth::id();
        $item->save();

        return response()->json($item->load('student:id,first_name,last_name,student_code'), 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $item = AbsenceRequest::with('student')->findOrFail($id);
        abort_unless(AttendanceAccess::canAccessStudent($item->student), 403);
        $item->delete();

        return response()->json(null, 204);
    }
}
