<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\AcademicYear;
use Illuminate\Http\JsonResponse;

class ContextController extends Controller
{
    /** کاربر جاری: مدیر است؟ پرونده کارمندی و تخصیص‌های سال جاری */
    public function me(): JsonResponse
    {
        $staffId = ClassbookAccess::staffId();
        $staff = $staffId ? Staff::find($staffId, ['id', 'first_name', 'last_name']) : null;
        $year = AcademicYear::where('is_current', true)->first(['id', 'title']);

        $assignments = ($staffId && $year)
            ? TeachingAssignment::where('staff_id', $staffId)
                ->where('academic_year_id', $year->id)
                ->with(['classroom:id,name,grade_id', 'subject:id,name'])
                ->get(['id', 'classroom_id', 'subject_id', 'academic_year_id', 'kind'])
            : collect();

        return response()->json([
            'is_manager' => ClassbookAccess::isManager(),
            'staff' => $staff,
            'academic_year' => $year,
            'assignments' => $assignments,
        ]);
    }

    /** دانش‌آموزان فعال یک کلاس (برای ثبت حضور) */
    public function roster(int $classroomId): JsonResponse
    {
        abort_unless(ClassbookAccess::teachesClassroom($classroomId), 403, 'این کلاس به شما تخصیص داده نشده است.');

        $students = Student::inClassroom($classroomId)
            ->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);

        return response()->json(['data' => $students]);
    }
}
