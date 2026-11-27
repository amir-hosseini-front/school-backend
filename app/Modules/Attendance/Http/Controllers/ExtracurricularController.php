<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** عضویت دانش‌آموزان در کلاس‌های فوق‌برنامه، جبرانی و خصوصی (برای ثبت حضور آن‌ها در دفتر کلاسی) */
class ExtracurricularController extends Controller
{
    public function index(): JsonResponse
    {
        $classrooms = Classroom::where('type', '!=', 'main')
            ->with(['grade:id,name', 'academicYear:id,title'])
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'grade_id', 'academic_year_id']);

        $counts = DB::table('classroom_student')
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->selectRaw('classroom_id, COUNT(*) as c')
            ->groupBy('classroom_id')
            ->pluck('c', 'classroom_id');

        return response()->json([
            'data' => $classrooms->map(fn ($c) => $c->setAttribute('members_count', (int) ($counts[$c->id] ?? 0)))->values(),
        ]);
    }

    public function members(int $classroomId): JsonResponse
    {
        $classroom = $this->classroom($classroomId);

        return response()->json(['data' => $this->memberList($classroom->id)]);
    }

    public function sync(Request $request, int $classroomId): JsonResponse
    {
        $classroom = $this->classroom($classroomId);

        $data = $request->validate([
            'student_ids' => ['present', 'array', 'max:500'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->where('school_id', SchoolContext::id())],
        ]);

        $ids = array_values(array_unique($data['student_ids']));

        DB::transaction(function () use ($classroom, $ids) {
            DB::table('classroom_student')->where('classroom_id', $classroom->id)->delete();
            if ($ids) {
                DB::table('classroom_student')->insert(array_map(fn ($id) => ['classroom_id' => $classroom->id, 'student_id' => $id], $ids));
            }
        });

        return response()->json(['data' => $this->memberList($classroom->id)]);
    }

    private function classroom(int $id): Classroom
    {
        $classroom = Classroom::findOrFail($id);
        abort_unless($classroom->type !== 'main', 422, 'این کلاس، کلاس اصلی است؛ دانش‌آموزان آن از پرونده‌شان تعیین می‌شود.');

        return $classroom;
    }

    private function memberList(int $classroomId)
    {
        return Student::whereIn('id', DB::table('classroom_student')->where('classroom_id', $classroomId)->select('student_id'))
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);
    }
}
