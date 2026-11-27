<?php

namespace App\Modules\OnlineExam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlineExam\Models\Question;
use App\Modules\OnlineExam\Support\ExamAccess;
use App\Modules\OnlineExam\Support\QuestionTypes;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** بانک سؤال: دسته‌بندی بر اساس درس، پایه، فصل و مبحث */
class QuestionBankController extends Controller
{
    private const MEDIA_RULE = ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,gif,mp3,m4a,wav,ogg,mp4,webm'];

    /** فهرست‌های لازم برای فرم و فیلتر بانک سؤال */
    public function meta(Request $request): JsonResponse
    {
        $staffId = ExamAccess::staffId();
        $mySubjectIds = (! ExamAccess::isManager() && $staffId)
            ? TeachingAssignment::where('staff_id', $staffId)->pluck('subject_id')->unique()->values()
            : null;

        $subjects = Subject::query()->when($mySubjectIds !== null, fn ($q) => $q->whereIn('id', $mySubjectIds))->orderBy('name')->get(['id', 'name']);

        $labels = Question::query()->selectRaw('chapter, topic, subject_id')->where(function ($q) {
            $q->whereNotNull('chapter')->orWhereNotNull('topic');
        })->distinct()->get();

        return response()->json([
            'is_manager' => ExamAccess::isManager(),
            'subjects' => $subjects,
            'all_subjects' => Subject::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
            'types' => QuestionTypes::LABELS,
            'chapters' => $labels->pluck('chapter')->filter()->unique()->values(),
            'topics' => $labels->pluck('topic')->filter()->unique()->values(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $stat = fn (string $expr) => DB::table('online_exam_answers')->selectRaw($expr)->whereColumn('online_exam_answers.question_id', 'qb_questions.id');

        $query = Question::query()
            ->select('qb_questions.*')
            ->selectSub($stat('COUNT(DISTINCT exam_question_id)'), 'usage_count')
            ->selectSub($stat('COUNT(is_correct)'), 'answered_count')
            ->selectSub($stat('COALESCE(SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END), 0)'), 'correct_count')
            ->with(['subject:id,name', 'grade:id,name']);

        foreach (['subject_id', 'grade_id', 'type', 'difficulty'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        foreach (['chapter', 'topic'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }
        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%';
            $query->where('text', 'like', $term);
        }
        if ($request->boolean('mine')) {
            $query->where('created_by', Auth::id());
        }

        return response()->json($query->orderByDesc('qb_questions.id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(Question::with(['subject:id,name', 'grade:id,name'])->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $this->validated($request);

        $q = new Question($d);
        $q->created_by = Auth::id();
        $q->save();

        return response()->json($q->load(['subject:id,name', 'grade:id,name']), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $q = $this->ownQuestion($id);
        $q->fill($this->validated($request))->save();

        return response()->json($q->load(['subject:id,name', 'grade:id,name']));
    }

    public function destroy(int $id): JsonResponse
    {
        $q = $this->ownQuestion($id);
        $this->dropMedia($q);
        $q->delete(); // نسخه‌های داخل آزمون‌ها (snapshot) دست‌نخورده می‌مانند

        return response()->json(null, 204);
    }

    public function uploadMedia(Request $request, int $id): JsonResponse
    {
        $q = $this->ownQuestion($id);
        $request->validate(['file' => self::MEDIA_RULE]);
        $upload = $request->file('file');

        $this->dropMedia($q);
        $q->forceFill([
            'media_path' => Storage::disk('local')->putFile('exams/'.SchoolContext::id().'/questions', $upload),
            'media_mime' => $upload->getClientMimeType(),
            'media_name' => mb_substr($upload->getClientOriginalName(), 0, 200),
        ])->save();

        return response()->json($q);
    }

    public function deleteMedia(int $id): JsonResponse
    {
        $q = $this->ownQuestion($id);
        $this->dropMedia($q);
        $q->forceFill(['media_path' => null, 'media_mime' => null, 'media_name' => null])->save();

        return response()->json($q);
    }

    public function media(int $id): StreamedResponse
    {
        $q = Question::findOrFail($id);
        abort_unless($q->media_path && Storage::disk('local')->exists($q->media_path), 404, 'فایلی پیوست نشده است.');

        return Storage::disk('local')->response($q->media_path, $q->media_name, ['Content-Type' => $q->media_mime ?: 'application/octet-stream']);
    }

    // ---------- ابزارها ----------

    private function ownQuestion(int $id): Question
    {
        $q = Question::findOrFail($id);
        abort_unless(ExamAccess::isManager() || (int) $q->created_by === (int) Auth::id(), 403, 'فقط سازنده سؤال یا مدیر می‌تواند آن را تغییر دهد.');

        return $q;
    }

    private function dropMedia(Question $q): void
    {
        if ($q->media_path) {
            Storage::disk('local')->delete($q->media_path);
        }
    }

    private function validated(Request $request): array
    {
        $school = SchoolContext::id();

        $d = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', $school)],
            'chapter' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(QuestionTypes::TYPES)],
            'text' => ['required', 'string', 'max:5000'],
            'data' => ['required', 'array'],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'default_points' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
        ]);

        abort_unless(ExamAccess::teachesSubject((int) $d['subject_id']), 403, 'این درس به شما تخصیص داده نشده است.');

        $d['data'] = QuestionTypes::validateData($d['type'], $d['text'], $d['data']);
        $d['default_points'] = $d['default_points'] ?? 1;
        $d['difficulty'] = $d['difficulty'] ?? 'medium';

        return $d;
    }
}
