<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grades\Models\StudentReward;
use App\Modules\Grades\Support\GradesAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** تشویق و امتیازهای آموزشی دانش‌آموز */
class RewardController extends Controller
{
    public function index(int $studentId): JsonResponse
    {
        $student = $this->student($studentId);
        $rewards = StudentReward::where('student_id', $student->id)->orderByDesc('reward_date')->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $rewards, 'total_points' => (int) $rewards->sum('points')]);
    }

    public function store(Request $request, int $studentId): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $student = $this->student($studentId);

        $d = $request->validate([
            'kind' => ['required', Rule::in(['praise', 'point'])],
            'title' => ['required', 'string', 'max:200'],
            'points' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'reward_date' => ['required', 'date'],
        ]);

        $reward = new StudentReward($d + ['student_id' => $student->id, 'points' => $d['points'] ?? 0]);
        $reward->given_by = Auth::id();
        $reward->save();

        return response()->json($reward, 201);
    }

    public function destroy(int $studentId, int $rewardId): JsonResponse
    {
        $student = $this->student($studentId);
        $reward = StudentReward::where('student_id', $student->id)->where('id', $rewardId)->firstOrFail();
        abort_unless(GradesAccess::isManager() || (int) $reward->given_by === (int) Auth::id(), 403, 'فقط ثبت‌کننده یا مدیر می‌تواند حذف کند.');
        $reward->delete();

        return response()->json(null, 204);
    }

    private function student(int $id): Student
    {
        $student = Student::findOrFail($id);
        abort_unless(GradesAccess::canAccessStudent($student), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        return $student;
    }
}
