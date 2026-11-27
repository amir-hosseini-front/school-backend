<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Students\Models\Student;
use App\Support\Audit\AuditLog;
use App\Support\Digits;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudentController extends CrudController
{
    protected array $searchable = ['first_name', 'last_name', 'student_code', 'national_id', 'mobile', 'file_number'];
    protected array $filterable = ['status', 'gender', 'current_grade_id', 'current_classroom_id'];
    protected array $with = ['grade', 'classroom'];

    protected function model(): string
    {
        return Student::class;
    }

    protected function beforeValidation(Request $request): void
    {
        $request->merge(Digits::normalize($request->all(), ['national_id', 'mobile', 'phone', 'student_code', 'file_number']));
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $term = Digits::toLatin($term);

        $query->where(function (Builder $w) use ($term) {
            foreach ($this->searchable as $column) {
                $w->orWhere($column, 'like', "%{$term}%");
            }
            // جست‌وجوی «نام و نام خانوادگی» با هم (MySQL/MariaDB/PostgreSQL)
            $w->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$term}%"]);
        });
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'father_name' => ['nullable', 'string', 'max:100'],
            'national_id' => [
                'nullable', 'digits:10',
                Rule::unique('students', 'national_id')->where('school_id', $school)->ignore($record?->id),
            ],
            // هنگام ایجاد خالی = تولید خودکار
            'student_code' => [
                $record ? 'required' : 'nullable', 'string', 'max:30',
                Rule::unique('students', 'student_code')->where('school_id', $school)->ignore($record?->id),
            ],
            'file_number' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'field_of_study' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(Student::STATUSES)],
            'current_grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', $school)],
            'current_classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'enrolled_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function show(int $id): JsonResponse
    {
        $student = Student::with([
            'grade', 'classroom', 'guardians',
            'enrollments.academicYear', 'enrollments.grade', 'enrollments.classroom',
            'subjects',
        ])->findOrFail($id);

        return response()->json($student);
    }

    public function photo(Request $request, int $id): JsonResponse
    {
        $student = Student::findOrFail($id);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        if ($student->photo_path) {
            Storage::disk('public')->delete($student->photo_path);
        }

        $path = $request->file('photo')->store("students/{$student->school_id}", 'public');
        $student->update(['photo_path' => $path]);
        AuditLog::note($student, 'photo_changed');

        return response()->json($student->fresh(['grade', 'classroom']));
    }

    /** ویرایش گروهی: تغییر وضعیت یا انتقال به کلاس */
    public function bulk(Request $request): JsonResponse
    {
        $school = SchoolContext::id();

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['set_status', 'set_classroom'])],
            'status' => ['required_if:action,set_status', Rule::in(Student::STATUSES)],
            'classroom_id' => ['required_if:action,set_classroom', Rule::exists('classrooms', 'id')->where('school_id', $school)],
        ]);

        $students = Student::whereIn('id', $data['ids'])->get();
        $classroom = $data['action'] === 'set_classroom' ? Classroom::findOrFail($data['classroom_id']) : null;

        DB::transaction(function () use ($students, $data, $classroom) {
            foreach ($students as $student) {
                if ($classroom) {
                    $student->update(['current_classroom_id' => $classroom->id, 'current_grade_id' => $classroom->grade_id]);
                } else {
                    $student->update(['status' => $data['status']]);
                }
            }
        });

        return response()->json(['updated' => $students->count()]);
    }

    /** تاریخچه تغییرات پرونده */
    public function history(int $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        $logs = AuditLog::where('auditable_type', Student::class)
            ->where('auditable_id', $student->id)
            ->with('user:id,name')
            ->latest('id')
            ->limit(200)
            ->get();

        return response()->json(['data' => $logs]);
    }

    /** درس‌های انتخابی یک سال تحصیلی */
    public function syncSubjects(Request $request, int $id): JsonResponse
    {
        $school = SchoolContext::id();
        $student = Student::findOrFail($id);

        $data = $request->validate([
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school)],
            'subject_ids' => ['present', 'array'],
            'subject_ids.*' => ['integer', Rule::exists('subjects', 'id')->where('school_id', $school)],
        ]);

        $ids = array_values(array_unique($data['subject_ids']));

        DB::transaction(function () use ($student, $data, $ids) {
            DB::table('student_subject')
                ->where('student_id', $student->id)
                ->where('academic_year_id', $data['academic_year_id'])
                ->delete();

            if ($ids) {
                DB::table('student_subject')->insert(array_map(fn ($sid) => [
                    'student_id' => $student->id,
                    'subject_id' => $sid,
                    'academic_year_id' => $data['academic_year_id'],
                ], $ids));
            }
        });

        AuditLog::note($student, 'subjects_updated', ['academic_year_id' => $data['academic_year_id'], 'subject_ids' => $ids]);

        return response()->json(['subject_ids' => $ids]);
    }
}
