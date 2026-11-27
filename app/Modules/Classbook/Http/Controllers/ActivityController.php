<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Models\ClassActivity;
use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** فعالیت‌های گروهی و پروژه‌های کلاسی */
class ActivityController extends Controller
{
    private const WITH = ['classroom:id,name', 'staff:id,first_name,last_name', 'students:id,first_name,last_name'];

    public function index(Request $request): JsonResponse
    {
        $query = ClassActivity::query()->with(self::WITH);

        if (! ClassbookAccess::isManager()) {
            $query->where('staff_id', ClassbookAccess::staffId() ?? 0);
        }
        foreach (['classroom_id', 'session_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        return response()->json(['data' => $query->orderByDesc('activity_date')->orderByDesc('id')->limit(200)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $this->validated($request);
        $activity = new ClassActivity(collect($data)->except('student_ids')->all());
        $activity->staff_id = $this->staffFor($data);

        DB::transaction(function () use ($activity, $data) {
            $activity->save();
            $activity->students()->sync($data['student_ids'] ?? []);
        });

        return response()->json($activity->load(self::WITH), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $activity = $this->findAccessible($id);
        $data = $this->validated($request);

        DB::transaction(function () use ($activity, $data) {
            $activity->update(collect($data)->except('student_ids')->all());
            $activity->students()->sync($data['student_ids'] ?? []);
        });

        return response()->json($activity->load(self::WITH));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->findAccessible($id)->delete();

        return response()->json(null, 204);
    }

    private function findAccessible(int $id): ClassActivity
    {
        $activity = ClassActivity::findOrFail($id);
        abort_unless(ClassbookAccess::isManager() || (int) $activity->staff_id === (int) ClassbookAccess::staffId(), 403);

        return $activity;
    }

    private function staffFor(array $data): int
    {
        if (! empty($data['session_id'])) {
            return (int) ClassSession::findOrFail($data['session_id'])->staff_id;
        }

        return ClassbookAccess::requireStaffId();
    }

    private function validated(Request $request): array
    {
        $school = SchoolContext::id();

        $data = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'session_id' => ['nullable', Rule::exists('class_sessions', 'id')->where('school_id', $school)],
            'type' => ['required', Rule::in(['group', 'project', 'other'])],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'activity_date' => ['required', 'date'],
            'student_ids' => ['nullable', 'array', 'max:200'],
            'student_ids.*' => ['integer'],
        ]);

        abort_unless(ClassbookAccess::teachesClassroom((int) $data['classroom_id']), 403, 'این کلاس به شما تخصیص داده نشده است.');

        if (! empty($data['session_id'])) {
            abort_unless(ClassbookAccess::canAccessSession(ClassSession::findOrFail($data['session_id'])), 403);
        }

        $ids = array_values(array_unique($data['student_ids'] ?? []));
        if ($ids && Student::whereIn('id', $ids)->inClassroom((int) $data['classroom_id'])->count() !== count($ids)) {
            throw ValidationException::withMessages(['student_ids' => ['فهرست شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
        }
        $data['student_ids'] = $ids;

        return $data;
    }
}
