<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Grades\Models\ReportCard;
use App\Modules\Grades\Models\ReportCardShare;
use App\Modules\Grades\Support\GradesAccess;
use App\Modules\Grades\Support\ReportCardBuilder;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** پیش‌نمایش، صدور، آرشیو و اشتراک‌گذاری امن کارنامه */
class ReportCardController extends Controller
{
    public function preview(Request $request): JsonResponse
    {
        [$student, $term, $kind] = $this->input($request);
        abort_unless(GradesAccess::canAccessStudent($student), 403, 'این دانش‌آموز عضو کلاس‌های شما نیست.');

        return response()->json(ReportCardBuilder::build($student, $term, $kind));
    }

    /** صدور کارنامه: نسخه ثابت ذخیره می‌شود (نسخه قبلی در آرشیو می‌ماند) */
    public function issue(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        [$student, $term, $kind] = $this->input($request);

        return response()->json($this->store($student, $term, $kind), 201);
    }

    /** صدور کارنامه برای همه دانش‌آموزان فعال یک کلاس */
    public function issueClass(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', SchoolContext::id())],
            'term_id' => ['required', Rule::exists('terms', 'id')->where('school_id', SchoolContext::id())],
            'kind' => ['required', Rule::in(['midterm', 'final'])],
        ]);

        $term = Term::with('academicYear:id,title')->findOrFail($d['term_id']);
        $students = Student::inClassroom((int) $d['classroom_id'])->where('status', 'active')->get();

        foreach ($students as $student) {
            $this->store($student, $term, $d['kind']);
        }

        return response()->json(['issued' => $students->count()], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['student_id' => ['nullable', 'integer'], 'academic_year_id' => ['nullable', 'integer']]);

        $query = ReportCard::query()->with('student:id,first_name,last_name,student_code,current_classroom_id');

        $ids = GradesAccess::classroomIds();
        if ($ids !== null) {
            $query->whereIn('student_id', Student::whereIn('current_classroom_id', $ids)->select('id'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->query('academic_year_id'));
        }
        if (! $request->boolean('all_versions')) {
            $query->where('is_current', true);
        }

        $cards = $query->orderByDesc('issued_at')->limit(300)->get()->map(fn ($c) => [
            'id' => $c->id,
            'student_id' => $c->student_id,
            'student' => $c->student?->full_name,
            'student_code' => $c->student?->student_code,
            'academic_year' => $c->data['academic_year']['title'] ?? null,
            'term' => $c->data['term']['title'] ?? null,
            'kind' => $c->kind,
            'version' => $c->version,
            'is_current' => $c->is_current,
            'issued_at' => $c->issued_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $cards]);
    }

    public function show(int $id): JsonResponse
    {
        $card = $this->findCard($id);

        return response()->json(['id' => $card->id, 'version' => $card->version, 'issued_at' => $card->issued_at, 'data' => $card->data]);
    }

    // ---------- اشتراک‌گذاری امن ----------

    public function shares(int $id): JsonResponse
    {
        $card = $this->findCard($id);

        return response()->json(['data' => $card->shares()->latest('id')->get()->map(fn ($s) => [
            'id' => $s->id,
            'token' => $s->token,
            'expires_at' => $s->expires_at->toIso8601String(),
            'revoked' => (bool) $s->revoked_at,
            'active' => $s->isActive(),
            'views' => $s->views,
        ])]);
    }

    public function share(Request $request, int $id): JsonResponse
    {
        $card = $this->findCard($id);
        $d = $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:90']]);

        $share = new ReportCardShare([
            'report_card_id' => $card->id,
            'token' => Str::random(48),
            'expires_at' => now()->addDays($d['days'] ?? 7),
            'created_by' => Auth::id(),
        ]);
        $share->save();

        return response()->json(['id' => $share->id, 'token' => $share->token, 'expires_at' => $share->expires_at->toIso8601String()], 201);
    }

    public function revoke(int $id, int $shareId): JsonResponse
    {
        $card = $this->findCard($id);
        $card->shares()->where('id', $shareId)->firstOrFail()->forceFill(['revoked_at' => now()])->save();

        return response()->json(null, 204);
    }

    /** مشاهده عمومی با لینک امن (بدون ورود). لینک منقضی یا ابطال‌شده ۴۰۴ می‌دهد. */
    public function publicShow(string $token): JsonResponse
    {
        $share = ReportCardShare::where('token', $token)->first();
        abort_unless($share && $share->isActive() && $share->card, 404, 'این لینک معتبر نیست یا منقضی شده است.');

        $share->increment('views');

        return response()->json(['data' => $share->card->data, 'expires_at' => $share->expires_at->toIso8601String()])
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }

    // ---------- ابزارها ----------

    private function input(Request $request): array
    {
        $school = SchoolContext::id();
        $d = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', $school)],
            'term_id' => ['required', Rule::exists('terms', 'id')->where('school_id', $school)],
            'kind' => ['required', Rule::in(['midterm', 'final'])],
        ]);

        return [Student::findOrFail($d['student_id']), Term::with('academicYear:id,title')->findOrFail($d['term_id']), $d['kind']];
    }

    private function store(Student $student, Term $term, string $kind): ReportCard
    {
        $data = ReportCardBuilder::build($student, $term, $kind);

        $previous = ReportCard::where('student_id', $student->id)->where('term_id', $term->id)->where('kind', $kind);
        $version = (int) (clone $previous)->max('version') + 1;
        (clone $previous)->update(['is_current' => false]);

        $card = new ReportCard([
            'student_id' => $student->id,
            'academic_year_id' => $term->academic_year_id,
            'term_id' => $term->id,
            'kind' => $kind,
            'version' => $version,
            'is_current' => true,
            'data' => $data,
            'issued_by' => Auth::id(),
            'issued_at' => now(),
        ]);
        $card->save();

        return $card;
    }

    private function findCard(int $id): ReportCard
    {
        $card = ReportCard::with('student')->findOrFail($id);
        abort_unless($card->student && GradesAccess::canAccessStudent($card->student), 403);

        return $card;
    }
}
