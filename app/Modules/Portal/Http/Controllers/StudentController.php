<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\PortalData;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** داده‌های تحصیلی دانش‌آموز برای پنل: پروفایل، نمرات، حضور و غیاب، تکالیف و فوق‌برنامه */
class StudentController extends Controller
{
    /** پروفایل کاربر جاری و اتصال او به پرونده دانش‌آموز/ولی */
    public function me(): JsonResponse
    {
        $user = PortalAccess::user();
        $guardian = PortalAccess::guardian();
        $student = PortalAccess::student();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'mobile' => $user->mobile,
                'roles' => $user->getRoleNames(),
            ],
            'kind' => $guardian ? 'guardian' : ($student ? 'student' : (PortalAccess::isManager() ? 'manager' : 'none')),
            'guardian' => $guardian ? [
                'id' => $guardian->id,
                'full_name' => $guardian->full_name,
                'mobile' => $guardian->mobile,
                'children' => PortalData::studentsPayload(PortalAccess::children()),
            ] : null,
            'student' => $student ? PortalData::studentBrief($student) : null,
            'students' => PortalData::studentsPayload(PortalAccess::accessible()),
        ]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => PortalData::studentsPayload(PortalAccess::accessible())]);
    }

    public function show(int $id): JsonResponse
    {
        $student = PortalAccess::requireStudent($id);

        return response()->json([
            'student' => PortalData::studentBrief($student),
            'guardians' => $student->guardians->map(fn ($g) => [
                'id' => $g->id,
                'full_name' => $g->full_name,
                'mobile' => $g->mobile,
                'relation' => $g->pivot->relation ?? null,
                'is_primary' => (bool) ($g->pivot->is_primary ?? false),
            ])->values()->all(),
            'classrooms' => $this->classrooms($student),
            'summary' => PortalData::summary($student, PortalAccess::user()),
        ]);
    }

    public function grades(int $id): JsonResponse
    {
        return response()->json(PortalData::grades(PortalAccess::requireStudent($id)));
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $d = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return response()->json(PortalData::attendance(PortalAccess::requireStudent($id), $d['from'] ?? null, $d['to'] ?? null));
    }

    /** ثبت درخواست موجه‌سازی غیبت توسط والدین (در انتظار تأیید مدرسه) */
    public function storeAbsenceRequest(Request $request, int $id): JsonResponse
    {
        $student = PortalAccess::requireStudent($id);

        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $row = new AbsenceRequest();
        $row->fill($data + ['student_id' => $student->id]);
        $row->school_id = $student->school_id;
        $row->guardian_id = PortalAccess::guardian()?->id;
        $row->channel = 'parent_portal';
        $row->status = 'pending';
        $row->requested_by = Auth::id();
        $row->save();

        return response()->json([
            'id' => $row->id,
            'from_date' => $row->from_date?->format('Y-m-d'),
            'to_date' => $row->to_date?->format('Y-m-d'),
            'reason' => $row->reason,
            'status' => $row->status,
            'channel' => $row->channel,
        ], 201);
    }

    public function tasks(int $id): JsonResponse
    {
        return response()->json(PortalData::tasks(PortalAccess::requireStudent($id)));
    }

    /** کلاس‌های فوق‌برنامه/جبرانی که دانش‌آموز عضو آن‌هاست */
    public function extracurricular(int $id): JsonResponse
    {
        $student = PortalAccess::requireStudent($id);

        $classrooms = DB::table('classroom_student as cs')
            ->join('classrooms as c', 'c.id', '=', 'cs.classroom_id')
            ->where('cs.student_id', $student->id)
            ->select(['c.id', 'c.name', 'c.type'])
            ->get();

        return response()->json([
            'student' => PortalData::studentBrief($student),
            'classrooms' => $classrooms,
            'main_classroom' => $student->classroom?->name,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function classrooms(Student $student): array
    {
        return DB::table('classroom_student as cs')
            ->join('classrooms as c', 'c.id', '=', 'cs.classroom_id')
            ->where('cs.student_id', $student->id)
            ->select(['c.id', 'c.name'])
            ->get()
            ->all();
    }
}
