<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Classbook\Models\ClassSessionAttendance;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    private const LIST_WITH = ['classroom:id,name,grade_id', 'subject:id,name', 'staff:id,first_name,last_name'];

    public function index(Request $request): JsonResponse
    {
        $query = ClassSession::query()
            ->with(self::LIST_WITH)
            ->withCount([
                'attendances as present_count' => fn ($q) => $q->where('status', 'present'),
                'attendances as absent_count' => fn ($q) => $q->where('status', 'absent'),
                'attendances as late_count' => fn ($q) => $q->where('status', 'late'),
            ]);

        if (! ClassbookAccess::isManager()) {
            $query->where('staff_id', ClassbookAccess::staffId() ?? 0);
        }

        foreach (['classroom_id', 'subject_id', 'staff_id', 'status'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        if ($request->filled('from')) {
            $query->whereDate('session_date', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('session_date', '<=', $request->query('to'));
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('session_date')->orderByDesc('id')->paginate($perPage));
    }

    public function show(int $id): JsonResponse
    {
        return response()->json($this->loadFull($this->findAccessible($id)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $this->validated($request);

        // ثبت آفلاین: ارسال دوباره همان جلسه، رکورد تکراری نمی‌سازد
        if (! empty($data['client_uuid'])) {
            $existing = ClassSession::where('client_uuid', $data['client_uuid'])->first();
            if ($existing) {
                abort_unless(ClassbookAccess::canAccessSession($existing), 403);

                return response()->json($this->loadFull($existing));
            }
        }

        $classroom = Classroom::findOrFail($data['classroom_id']);
        $staffId = $this->resolveStaffId($data);
        $this->assertAssigned($classroom->id, $data['subject_id']);
        $this->assertStudents($data, $classroom->id);

        $session = DB::transaction(function () use ($data, $classroom, $staffId) {
            $session = new ClassSession($this->sessionFields($data));
            $session->academic_year_id = $classroom->academic_year_id;
            $session->staff_id = $staffId;
            $session->created_by = Auth::id();
            $session->save();
            $this->syncAttendances($session, $data);

            return $session;
        });

        return response()->json($this->loadFull($session), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $session = $this->findAccessible($id);
        $data = $this->validated($request);

        $classroom = Classroom::findOrFail($data['classroom_id']);
        $this->assertAssigned($classroom->id, $data['subject_id']);
        $this->assertStudents($data, $classroom->id);

        DB::transaction(function () use ($session, $data, $classroom) {
            $session->fill($this->sessionFields($data));
            $session->academic_year_id = $classroom->academic_year_id;
            if (ClassbookAccess::isManager() && ! empty($data['staff_id'])) {
                $session->staff_id = $data['staff_id'];
            }
            $session->save();
            $this->syncAttendances($session, $data);
        });

        return response()->json($this->loadFull($session->refresh()));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->findAccessible($id)->delete();

        return response()->json(null, 204);
    }

    // ---------- ابزارها ----------

    private function findAccessible(int $id): ClassSession
    {
        $session = ClassSession::findOrFail($id);
        abort_unless(ClassbookAccess::canAccessSession($session), 403, 'دسترسی به این جلسه مجاز نیست.');

        return $session;
    }

    private function loadFull(ClassSession $session): ClassSession
    {
        return $session->load([
            'classroom:id,name,grade_id', 'subject:id,name', 'staff:id,first_name,last_name',
            'curriculumItem:id,title',
            'attendances.student:id,first_name,last_name,student_code,photo_path',
            'activities.students:id,first_name,last_name',
        ]);
    }

    private function sessionFields(array $data): array
    {
        return array_intersect_key($data, array_flip([
            'client_uuid', 'subject_id', 'classroom_id', 'session_date', 'start_time', 'end_time',
            'status', 'not_held_reason', 'topic', 'content', 'curriculum_item_id',
        ]));
    }

    private function resolveStaffId(array $data): int
    {
        if (ClassbookAccess::isManager()) {
            $id = $data['staff_id'] ?? ClassbookAccess::staffId();
            if (! $id) {
                throw ValidationException::withMessages(['staff_id' => ['معلم جلسه را انتخاب کنید.']]);
            }

            return (int) $id;
        }

        return ClassbookAccess::requireStaffId();
    }

    private function assertAssigned(int $classroomId, int $subjectId): void
    {
        if (! ClassbookAccess::teachesClassroom($classroomId, $subjectId)) {
            throw ValidationException::withMessages(['classroom_id' => ['این کلاس و درس به شما تخصیص داده نشده است.']]);
        }
    }

    private function assertStudents(array $data, int $classroomId): void
    {
        $ids = collect($data['attendances'] ?? [])->pluck('student_id')->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $valid = Student::whereIn('id', $ids)->inClassroom($classroomId)->count();
        if ($valid !== $ids->count()) {
            throw ValidationException::withMessages(['attendances' => ['فهرست حضور شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
        }
    }

    private function syncAttendances(ClassSession $session, array $data): void
    {
        ClassSessionAttendance::where('session_id', $session->id)->delete();

        if (($data['status'] ?? 'held') !== 'held') {
            return;
        }

        $rows = collect($data['attendances'] ?? [])->keyBy('student_id')->map(fn ($a) => [
            'session_id' => $session->id,
            'student_id' => $a['student_id'],
            'status' => $a['status'],
            'participation' => $a['participation'] ?? null,
            'note' => $a['note'] ?? null,
        ])->values()->all();

        if ($rows) {
            ClassSessionAttendance::insert($rows);
        }
    }

    private function validated(Request $request): array
    {
        $school = SchoolContext::id();
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $data = $request->validate([
            'client_uuid' => ['nullable', 'uuid'],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
            'session_date' => ['required', 'date'],
            'start_time' => $time,
            'end_time' => $time,
            'status' => ['required', Rule::in(['held', 'not_held'])],
            'not_held_reason' => ['required_if:status,not_held', 'nullable', 'string', 'max:255'],
            'topic' => ['required_if:status,held', 'nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:20000'],
            'curriculum_item_id' => ['nullable', Rule::exists('curriculum_items', 'id')->where('school_id', $school)],
            'attendances' => ['nullable', 'array', 'max:200'],
            'attendances.*.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $school)],
            'attendances.*.status' => ['required', Rule::in(ClassSessionAttendance::STATUSES)],
            'attendances.*.participation' => ['nullable', 'integer', 'min:1', 'max:5'],
            'attendances.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($data['start_time']) && ! empty($data['end_time']) && $data['end_time'] <= $data['start_time']) {
            throw ValidationException::withMessages(['end_time' => ['ساعت پایان باید بعد از ساعت شروع باشد.']]);
        }

        return $data;
    }
}
