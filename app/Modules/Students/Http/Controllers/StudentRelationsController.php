<?php

namespace App\Modules\Students\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentMedical;
use App\Support\Audit\AuditLog;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** اولیا، سوابق تحصیلی و اطلاعات پزشکی یک دانش‌آموز */
class StudentRelationsController extends Controller
{
    private const PIVOT_FLAGS = ['is_primary', 'is_emergency', 'can_view_grades', 'can_view_attendance', 'can_pay', 'receive_sms'];

    // ---------- اولیا ----------

    public function attachGuardian(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $request->merge(Digits::normalize($request->all(), ['national_id', 'mobile']));

        $data = $request->validate([
            'guardian_id' => ['nullable', Rule::exists('guardians', 'id')->where('school_id', SchoolContext::id())],
            'first_name' => ['required_without:guardian_id', 'nullable', 'string', 'max:100'],
            'last_name' => ['required_without:guardian_id', 'nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'digits:10'],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'job' => ['nullable', 'string', 'max:100'],
            'relation' => ['required', Rule::in(['father', 'mother', 'guardian', 'other'])],
            ...$this->flagRules(),
        ]);

        $guardian = ! empty($data['guardian_id'])
            ? Guardian::findOrFail($data['guardian_id'])
            : $this->findOrCreateGuardian($data);

        if ($student->guardians()->where('guardians.id', $guardian->id)->exists()) {
            return response()->json(['message' => 'این ولی قبلاً به این دانش‌آموز متصل شده است.'], 422);
        }

        $pivot = ['relation' => $data['relation']] + $this->flags($data);

        DB::transaction(function () use ($student, $guardian, $pivot) {
            if (! empty($pivot['is_primary'])) {
                DB::table('guardian_student')->where('student_id', $student->id)->update(['is_primary' => false]);
            }
            $student->guardians()->attach($guardian->id, $pivot);
        });

        AuditLog::note($student, 'guardian_attached', ['guardian' => $guardian->full_name, 'relation' => $data['relation']]);

        return response()->json($student->guardians()->get(), 201);
    }

    public function updateGuardian(Request $request, int $id, int $guardianId): JsonResponse
    {
        $student = Student::findOrFail($id);
        abort_unless($student->guardians()->where('guardians.id', $guardianId)->exists(), 404);

        $data = $request->validate([
            'relation' => ['sometimes', Rule::in(['father', 'mother', 'guardian', 'other'])],
            ...$this->flagRules(),
        ]);

        DB::transaction(function () use ($student, $guardianId, $data) {
            if (! empty($data['is_primary'])) {
                DB::table('guardian_student')->where('student_id', $student->id)->update(['is_primary' => false]);
            }
            $student->guardians()->updateExistingPivot($guardianId, $data);
        });

        AuditLog::note($student, 'guardian_access_changed', ['guardian_id' => $guardianId] + $data);

        return response()->json($student->guardians()->get());
    }

    public function detachGuardian(int $id, int $guardianId): JsonResponse
    {
        $student = Student::findOrFail($id);
        $guardian = $student->guardians()->where('guardians.id', $guardianId)->firstOrFail();

        $student->guardians()->detach($guardianId);
        AuditLog::note($student, 'guardian_detached', ['guardian' => $guardian->full_name]);

        return response()->json(null, 204);
    }

    // ---------- سوابق تحصیلی ----------

    public function addEnrollment(Request $request, int $id): JsonResponse
    {
        $school = SchoolContext::id();
        $student = Student::findOrFail($id);

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school)],
            'grade_id' => ['required', Rule::exists('grades', 'id')->where('school_id', $school)],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'status' => ['required', Rule::in(StudentEnrollment::STATUSES)],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'set_current' => ['boolean'],
        ]);

        $setCurrent = (bool) ($data['set_current'] ?? false);
        unset($data['set_current']);

        DB::transaction(function () use ($student, $data, $setCurrent) {
            $student->enrollments()->create($data);

            if ($setCurrent) {
                $student->update([
                    'current_grade_id' => $data['grade_id'],
                    'current_classroom_id' => $data['classroom_id'] ?? null,
                    'status' => match ($data['status']) {
                        'transferred_out' => 'transferred',
                        'graduated' => 'graduated',
                        'dropped' => 'dropped',
                        default => 'active',
                    },
                ]);
            }
        });

        AuditLog::note($student, 'enrollment_added', ['status' => $data['status'], 'academic_year_id' => $data['academic_year_id'], 'grade_id' => $data['grade_id']]);

        return response()->json(
            $student->enrollments()->with(['academicYear', 'grade', 'classroom'])->get(),
            201
        );
    }

    public function deleteEnrollment(int $id, int $enrollmentId): JsonResponse
    {
        $student = Student::findOrFail($id);
        $student->enrollments()->where('id', $enrollmentId)->firstOrFail()->delete();
        AuditLog::note($student, 'enrollment_deleted', ['enrollment_id' => $enrollmentId]);

        return response()->json(null, 204);
    }

    // ---------- پزشکی (دسترسی محدود) ----------

    public function medical(int $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        return response()->json(
            StudentMedical::where('student_id', $student->id)->first() ?? new StudentMedical(['student_id' => $student->id])
        );
    }

    public function updateMedical(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        $data = $request->validate([
            'blood_type' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'conditions' => ['nullable', 'string', 'max:2000'],
            'medications' => ['nullable', 'string', 'max:2000'],
            'special_needs' => ['nullable', 'string', 'max:2000'],
            'special_permissions' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = StudentMedical::updateOrCreate(['student_id' => $student->id], $data);
        // فقط ثبت وقوع تغییر، بدون محتوای پزشکی
        AuditLog::note($student, 'medical_updated');

        return response()->json($record);
    }

    // ---------- ابزارها ----------

    private function flagRules(): array
    {
        return array_fill_keys(self::PIVOT_FLAGS, ['sometimes', 'boolean']);
    }

    private function flags(array $data): array
    {
        $defaults = ['is_primary' => false, 'is_emergency' => false, 'can_view_grades' => true, 'can_view_attendance' => true, 'can_pay' => false, 'receive_sms' => true];

        return array_merge($defaults, array_intersect_key($data, $defaults));
    }

    private function findOrCreateGuardian(array $data): Guardian
    {
        if (! empty($data['national_id'])) {
            $existing = Guardian::where('national_id', $data['national_id'])->first();
            if ($existing) {
                return $existing;
            }
        }

        return Guardian::create(array_intersect_key($data, array_flip(['first_name', 'last_name', 'national_id', 'mobile', 'email', 'job'])));
    }
}
