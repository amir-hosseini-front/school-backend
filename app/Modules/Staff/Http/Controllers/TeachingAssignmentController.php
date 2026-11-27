<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Structure\Models\Classroom;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تخصیص کلاس و درس به معلم (ساعات تدریس / موظفی / فوق‌برنامه) */
class TeachingAssignmentController extends Controller
{
    /** فهرست کلی تخصیص‌ها؛ برای ماژول‌های بعدی (برنامه هفتگی، حضور و غیاب و ...) */
    public function index(Request $request): JsonResponse
    {
        $query = TeachingAssignment::query()->with(['staff:id,first_name,last_name,personnel_code', 'classroom:id,name,grade_id', 'subject:id,name', 'academicYear:id,title']);

        foreach (['staff_id', 'academic_year_id', 'classroom_id', 'subject_id', 'kind'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        return response()->json(['data' => $query->orderByDesc('id')->get()]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $school = SchoolContext::id();
        $staff = Staff::findOrFail($id);

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school)],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'weekly_hours' => ['required', 'numeric', 'min:0.5', 'max:60'],
            'kind' => ['required', Rule::in(['regular', 'extracurricular'])],
        ]);

        $classroom = Classroom::findOrFail($data['classroom_id']);
        if ((int) $classroom->academic_year_id !== (int) $data['academic_year_id']) {
            throw ValidationException::withMessages(['classroom_id' => ['این کلاس متعلق به سال تحصیلی انتخاب‌شده نیست.']]);
        }

        $exists = TeachingAssignment::where('staff_id', $staff->id)
            ->where('academic_year_id', $data['academic_year_id'])
            ->where('classroom_id', $data['classroom_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('kind', $data['kind'])
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages(['subject_id' => ['این تخصیص قبلاً ثبت شده است.']]);
        }

        $assignment = TeachingAssignment::create($data + ['staff_id' => $staff->id]);
        AuditLog::note($staff, 'assignment_added', ['classroom_id' => $data['classroom_id'], 'subject_id' => $data['subject_id'], 'weekly_hours' => $data['weekly_hours']]);

        return response()->json($assignment->load(['academicYear', 'classroom', 'subject']), 201);
    }

    public function destroy(int $id, int $assignmentId): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        TeachingAssignment::where('staff_id', $staff->id)->where('id', $assignmentId)->firstOrFail()->delete();
        AuditLog::note($staff, 'assignment_deleted', ['id' => $assignmentId]);

        return response()->json(null, 204);
    }
}
