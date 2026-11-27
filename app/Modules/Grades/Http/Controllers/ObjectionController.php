<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grades\Models\Exam;
use App\Modules\Grades\Models\ExamScore;
use App\Modules\Grades\Models\GradeObjection;
use App\Modules\Grades\Support\GradeCalculator;
use App\Modules\Grades\Support\GradesAccess;
use App\Modules\Grades\Support\ScoreService;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** اعتراض به نمره: ثبت (توسط مدرسه از طرف دانش‌آموز/ولی) و بررسی توسط مدیر یا معاون */
class ObjectionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = GradeObjection::query()->with(['student:id,first_name,last_name,student_code', 'exam:id,title,subject_id,classroom_id,staff_id,max_score', 'exam.subject:id,name']);

        if (! GradesAccess::isManager()) {
            $query->whereIn('exam_id', Exam::where('staff_id', GradesAccess::staffId() ?? 0)->select('id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $rows = $query->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(200)->get();
        $scores = ExamScore::whereIn('exam_id', $rows->pluck('exam_id'))->whereIn('student_id', $rows->pluck('student_id'))->get()->groupBy('exam_id');

        return response()->json(['data' => $rows->map(fn ($o) => [
            'id' => $o->id,
            'student' => $o->student?->full_name,
            'student_id' => $o->student_id,
            'exam_id' => $o->exam_id,
            'exam' => $o->exam?->title,
            'subject' => $o->exam?->subject?->name,
            'max_score' => $o->exam?->max_score,
            'current_score' => optional(($scores[$o->exam_id] ?? collect())->firstWhere('student_id', $o->student_id))->score,
            'reason' => $o->reason,
            'status' => $o->status,
            'response' => $o->response,
            'new_score' => $o->new_score,
            'created_at' => $o->created_at?->toIso8601String(),
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        abort_unless($school, 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $d = $request->validate([
            'exam_id' => ['required', Rule::exists('exams', 'id')->where('school_id', $school)],
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $school)],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $exam = Exam::findOrFail($d['exam_id']);
        $student = Student::findOrFail($d['student_id']);
        abort_unless(GradesAccess::canAccessStudent($student), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        if ($exam->status !== 'approved') {
            throw ValidationException::withMessages(['exam_id' => ['فقط به نمره آزمون تأییدشده می‌شود اعتراض ثبت کرد.']]);
        }
        if (! ExamScore::where('exam_id', $exam->id)->where('student_id', $student->id)->exists()) {
            throw ValidationException::withMessages(['student_id' => ['برای این دانش‌آموز در این آزمون نمره‌ای ثبت نشده است.']]);
        }
        if (GradeObjection::where('exam_id', $exam->id)->where('student_id', $student->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['exam_id' => ['برای این نمره اعتراض در حال بررسی وجود دارد.']]);
        }

        $objection = new GradeObjection($d);
        $objection->requested_by = Auth::id();
        $objection->save();

        return response()->json($objection, 201);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $objection = GradeObjection::findOrFail($id);
        abort_unless($objection->status === 'pending', 422, 'این اعتراض قبلاً بررسی شده است.');

        $d = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected'])],
            'response' => ['required', 'string', 'max:2000'],
            'new_score' => ['nullable', 'numeric', 'min:0'],
        ]);

        $exam = Exam::findOrFail($objection->exam_id);

        if ($d['decision'] === 'accepted' && isset($d['new_score'])) {
            $scheme = GradeCalculator::scheme(GradeCalculator::stageIdOfClassroom($exam->classroom_id));
            if ($scheme['type'] !== 'numeric') {
                throw ValidationException::withMessages(['new_score' => ['اصلاح نمره توصیفی را از صفحه آزمون و با انتخاب سطح انجام دهید.']]);
            }
            if ($d['new_score'] > $exam->max_score) {
                throw ValidationException::withMessages(['new_score' => ["نمره نمی‌تواند بیشتر از {$exam->max_score} باشد."]]);
            }

            ScoreService::save(
                $exam,
                [['student_id' => $objection->student_id, 'score' => $d['new_score'], 'status' => 'scored']],
                "اصلاح بر اساس اعتراض #{$objection->id}: ".$d['response']
            );
        }

        $objection->forceFill([
            'status' => $d['decision'],
            'response' => $d['response'],
            'new_score' => $d['decision'] === 'accepted' ? ($d['new_score'] ?? null) : null,
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ])->save();

        return response()->json($objection);
    }
}
