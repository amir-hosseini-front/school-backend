<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grades\Models\AssessmentType;
use App\Modules\Grades\Models\Exam;
use App\Modules\Grades\Models\ExamScore;
use App\Modules\Grades\Models\ScoreChange;
use App\Modules\Grades\Support\GradeCalculator;
use App\Modules\Grades\Support\GradesAccess;
use App\Modules\Grades\Support\ScoreService;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamController extends Controller
{
    private const WITH = ['classroom:id,name', 'subject:id,name', 'term:id,title', 'type:id,name,kind', 'staff:id,first_name,last_name'];

    /** داده‌های لازم برای فرم آزمون: انواع ارزشیابی، ترم‌ها و کلاس/درس‌های معلم */
    public function meta(): JsonResponse
    {
        $year = AcademicYear::where('is_current', true)->first(['id', 'title']);
        $staffId = GradesAccess::staffId();

        $assignments = ($staffId && $year && ! GradesAccess::isManager())
            ? TeachingAssignment::where('staff_id', $staffId)->where('academic_year_id', $year->id)
                ->with(['classroom:id,name,grade_id', 'subject:id,name'])->get(['id', 'classroom_id', 'subject_id'])
            : collect();

        return response()->json([
            'is_manager' => GradesAccess::isManager(),
            'academic_year' => $year,
            'types' => AssessmentType::orderBy('sort_order')->orderBy('id')->get(),
            'terms' => Term::with('academicYear:id,title,is_current')->orderByDesc('starts_on')->get(['id', 'title', 'academic_year_id', 'starts_on', 'ends_on']),
            'assignments' => $assignments,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Exam::query()->with(self::WITH)->withCount([
            'scores as scored_count' => fn ($q) => $q->where('status', 'scored')->whereNotNull('score'),
        ]);

        if (! GradesAccess::isManager()) {
            $query->where('staff_id', GradesAccess::staffId() ?? 0);
        }
        foreach (['classroom_id', 'subject_id', 'term_id', 'status'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(int $id): JsonResponse
    {
        $exam = $this->find($id);
        $exam->load(self::WITH);

        $students = Student::inClassroom($exam->classroom_id)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);

        $scores = ExamScore::where('exam_id', $exam->id)->get()->keyBy('student_id');

        $changes = ScoreChange::where('exam_id', $exam->id)->latest('id')->limit(100)->get();
        $names = \App\Models\User::whereIn('id', $changes->pluck('changed_by'))->pluck('name', 'id');
        $studentNames = $students->keyBy('id');

        return response()->json([
            'exam' => $exam,
            'scheme' => GradeCalculator::scheme(GradeCalculator::stageIdOfClassroom($exam->classroom_id)),
            'rows' => $students->map(fn ($s) => [
                'student' => $s,
                'score' => ($r = $scores->get($s->id)) ? $r->only(['score', 'level_id', 'status', 'makeup_status', 'note']) : null,
            ])->values(),
            'changes' => $changes->map(fn ($c) => [
                'id' => $c->id,
                'student' => $studentNames[$c->student_id]->full_name ?? '#'.$c->student_id,
                'old_score' => $c->old_score,
                'new_score' => $c->new_score,
                'old_status' => $c->old_status,
                'new_status' => $c->new_status,
                'reason' => $c->reason,
                'by' => $names[$c->changed_by] ?? '—',
                'at' => $c->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $data = $this->validated($request);

        $classroom = Classroom::findOrFail($data['classroom_id']);
        $this->assertCanTeach($classroom->id, $data['subject_id']);

        $term = Term::findOrFail($data['term_id']);
        if ((int) $term->academic_year_id !== (int) $classroom->academic_year_id) {
            throw ValidationException::withMessages(['term_id' => ['این ترم متعلق به سال تحصیلی کلاس نیست.']]);
        }

        $type = AssessmentType::findOrFail($data['assessment_type_id']);
        $scheme = GradeCalculator::scheme(GradeCalculator::stageIdOfClassroom($classroom->id));

        $exam = new Exam($data);
        $exam->academic_year_id = $classroom->academic_year_id;
        $exam->staff_id = (GradesAccess::isManager() ? ($data['staff_id'] ?? null) : null) ?? GradesAccess::requireStaffId();
        // مقادیر پیش‌فرض از نوع ارزشیابی و معیار مقطع
        $exam->max_score = $scheme['type'] === 'numeric' ? ($data['max_score'] ?? $scheme['max']) : $scheme['max'];
        $exam->weight = $data['weight'] ?? $type->default_weight;
        $exam->period = $data['period'] ?? $type->period;
        $exam->status = 'draft';
        $exam->save();

        return response()->json($exam->load(self::WITH), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);
        $data = $this->validated($request);

        if ($exam->status === 'approved') {
            // پس از تأیید فقط عنوان و تاریخ تغییر می‌کند (تغییر وزن/سقف نمره، نتیجه‌ها را عوض می‌کند)
            $exam->fill(array_intersect_key($data, array_flip(['title', 'exam_date'])))->save();

            return response()->json($exam->load(self::WITH));
        }
        $this->assertEditable($exam);
        $this->assertCanTeach((int) $data['classroom_id'], (int) $data['subject_id']);

        $scheme = GradeCalculator::scheme(GradeCalculator::stageIdOfClassroom((int) $data['classroom_id']));
        if ($scheme['type'] !== 'numeric') {
            $data['max_score'] = $scheme['max'];
        }
        $exam->fill(array_filter($data, fn ($v) => $v !== null))->save();

        return response()->json($exam->load(self::WITH));
    }

    public function destroy(int $id): JsonResponse
    {
        $exam = $this->find($id);
        abort_unless(in_array($exam->status, ['draft', 'returned'], true), 422, 'آزمون ارسال‌شده یا تأییدشده قابل حذف نیست.');
        $exam->delete();

        return response()->json(null, 204);
    }

    /** ثبت نمره‌ها (پیش‌نویس؛ بعد از تأیید فقط مدیر و با دلیل) */
    public function saveScores(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);

        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.student_id' => ['required', 'integer'],
            'rows.*.score' => ['nullable', 'numeric'],
            'rows.*.level_id' => ['nullable', 'integer'],
            'rows.*.status' => ['nullable', Rule::in(ExamScore::STATUSES)],
            'rows.*.makeup_status' => ['nullable', Rule::in(['none', 'pending', 'done'])],
            'rows.*.note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($exam->status === 'approved') {
            abort_unless(GradesAccess::isManager(), 403, 'اصلاح نمره بعد از تأیید فقط با مدیر یا معاون است.');
        } else {
            $this->assertEditable($exam);
        }

        $ids = collect($data['rows'])->pluck('student_id')->unique();
        if (Student::whereIn('id', $ids)->inClassroom($exam->classroom_id)->count() !== $ids->count()) {
            throw ValidationException::withMessages(['rows' => ['فهرست شامل دانش‌آموزی است که عضو این کلاس نیست.']]);
        }

        $saved = ScoreService::save($exam, $data['rows'], $data['reason'] ?? null);

        return response()->json(['saved' => $saved]);
    }

    public function submit(int $id): JsonResponse
    {
        $exam = $this->find($id);
        $this->assertEditable($exam);
        abort_unless(ExamScore::where('exam_id', $exam->id)->exists(), 422, 'ابتدا نمره‌ها را ثبت کنید.');

        $exam->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'return_note' => null])->save();

        return response()->json($exam->load(self::WITH));
    }

    public function approve(int $id): JsonResponse
    {
        $exam = $this->find($id);
        abort_unless(in_array($exam->status, ['draft', 'submitted', 'returned'], true), 422, 'این آزمون قبلاً تأیید شده است.');
        abort_unless(ExamScore::where('exam_id', $exam->id)->exists(), 422, 'برای آزمون بدون نمره تأیید ممکن نیست.');

        $exam->forceFill(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now(), 'return_note' => null])->save();

        return response()->json($exam->load(self::WITH));
    }

    public function returnToTeacher(Request $request, int $id): JsonResponse
    {
        $exam = $this->find($id);
        abort_unless($exam->status === 'submitted', 422, 'فقط آزمون ارسال‌شده برگردانده می‌شود.');
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        $exam->forceFill(['status' => 'returned', 'return_note' => $data['note']])->save();

        return response()->json($exam->load(self::WITH));
    }

    // ---------- ابزارها ----------

    private function find(int $id): Exam
    {
        $exam = Exam::findOrFail($id);
        abort_unless(GradesAccess::isManager() || (int) $exam->staff_id === (int) GradesAccess::staffId(), 403, 'دسترسی به این آزمون مجاز نیست.');

        return $exam;
    }

    private function assertEditable(Exam $exam): void
    {
        abort_unless(in_array($exam->status, ['draft', 'returned'], true) || GradesAccess::isManager() && $exam->status === 'submitted', 422, 'آزمون ارسال‌شده یا تأییدشده قابل ویرایش نیست.');
    }

    private function assertCanTeach(int $classroomId, int $subjectId): void
    {
        if (! GradesAccess::teaches($classroomId, $subjectId)) {
            throw ValidationException::withMessages(['classroom_id' => ['این کلاس و درس به شما تخصیص داده نشده است.']]);
        }
    }

    private function validated(Request $request): array
    {
        $school = SchoolContext::id();

        return $request->validate([
            'term_id' => ['required', Rule::exists('terms', 'id')->where('school_id', $school)],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'assessment_type_id' => ['required', Rule::exists('assessment_types', 'id')->where('school_id', $school)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
            'title' => ['required', 'string', 'max:200'],
            'exam_date' => ['nullable', 'date'],
            'max_score' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'weight' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'period' => ['nullable', Rule::in(['midterm', 'final'])],
        ]);
    }
}
