<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comms\Models\Broadcast;
use App\Modules\Comms\Models\Survey;
use App\Modules\Comms\Models\SurveyResponse;
use App\Modules\Comms\Support\Audience;
use App\Modules\Comms\Support\Dispatcher;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** نظرسنجی و دریافت بازخورد (ناشناس یا با هویت) */
class SurveyController extends Controller
{
    // ---------- مدیر ----------
    public function index(): JsonResponse
    {
        $rows = Survey::orderByDesc('id')->get()->map(fn (Survey $s) => $s->toArray() + [
            'targets' => DB::table('comm_survey_targets')->where('survey_id', $s->id)->count(),
            'responses' => SurveyResponse::where('survey_id', $s->id)->count(),
        ]);

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $s = new Survey();
        $s->fill($this->validated($request) + ['status' => 'draft']);
        $s->created_by = Auth::id();
        $s->save();

        return response()->json($s, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        abort_unless($s->status === 'draft', 422, 'نظرسنجی بازشده قابل ویرایش نیست.');
        $s->fill($this->validated($request))->save();

        return response()->json($s);
    }

    public function destroy(int $id): JsonResponse
    {
        Survey::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** باز کردن نظرسنجی: ساخت فهرست مخاطبان و اعلان درون‌برنامه */
    public function open(int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        abort_unless($s->status === 'draft', 422, 'این نظرسنجی قبلاً باز شده است.');
        $sid = (int) $s->school_id;

        $recipients = Audience::resolve($sid, $s->audience);
        $userIds = collect($recipients)->pluck('user_id')->filter()->unique()->values();
        if ($userIds->isEmpty()) {
            throw ValidationException::withMessages(['audience' => ['هیچ‌یک از مخاطبان حساب کاربری ندارند تا بتوانند پاسخ دهند.']]);
        }

        DB::transaction(function () use ($s, $userIds, $sid) {
            foreach ($userIds as $uid) {
                DB::table('comm_survey_targets')->insertOrIgnore(['survey_id' => $s->id, 'user_id' => $uid]);
            }
            $s->forceFill(['status' => 'open'])->save();

            $b = new Broadcast();
            $b->fill([
                'kind' => 'message', 'category' => 'general', 'title' => 'نظرسنجی جدید: '.$s->title,
                'body' => 'شما به شرکت در نظرسنجی «'.$s->title.'» دعوت شده‌اید. از بخش «نظرسنجی‌ها» پاسخ دهید.',
                'audience' => $s->audience, 'channels' => ['inapp'], 'status' => 'draft',
            ]);
            $b->school_id = $sid;
            $b->created_by = Auth::id();
            $b->save();
            Dispatcher::send($b);
        });

        return response()->json(['targets' => $userIds->count(), 'survey' => $s->fresh()]);
    }

    public function close(int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        $s->forceFill(['status' => 'closed'])->save();

        return response()->json($s);
    }

    public function results(int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        $responses = SurveyResponse::where('survey_id', $s->id)->get();
        $out = [];

        foreach ($s->questions as $q) {
            $answers = $responses->map(fn ($r) => $r->answers[$q['id']] ?? null)->filter(fn ($a) => $a !== null && $a !== '')->values();
            $row = ['id' => $q['id'], 'text' => $q['text'], 'type' => $q['type'], 'answered' => $answers->count()];

            if ($q['type'] === 'rating') {
                $row['average'] = $answers->count() ? round($answers->avg(), 2) : null;
                $row['distribution'] = collect(range(1, 5))->mapWithKeys(fn ($n) => [$n => $answers->filter(fn ($a) => (int) $a === $n)->count()])->all();
            } elseif ($q['type'] === 'choice') {
                $row['counts'] = collect($q['options'])->mapWithKeys(fn ($o, $i) => [$o => $answers->filter(fn ($a) => (int) $a === $i)->count()])->all();
            } elseif ($q['type'] === 'yesno') {
                $row['counts'] = ['بله' => $answers->filter(fn ($a) => $a === true || $a === 1)->count(), 'خیر' => $answers->filter(fn ($a) => $a === false || $a === 0)->count()];
            } else {
                $row['texts'] = $answers->take(200)->all();
            }
            $out[] = $row;
        }

        return response()->json([
            'survey' => $s->only(['id', 'title', 'status', 'anonymous', 'description']),
            'targets' => DB::table('comm_survey_targets')->where('survey_id', $s->id)->count(),
            'responses' => $responses->count(),
            'questions' => $out,
        ]);
    }

    // ---------- کاربران ----------
    public function my(): JsonResponse
    {
        $uid = Auth::id();
        $ids = DB::table('comm_survey_targets')->where('user_id', $uid)->pluck('survey_id');
        $done = $ids->filter(fn ($sid) => SurveyResponse::where('survey_id', $sid)->where('respondent_key', $this->key((int) $sid))->exists())->values()->all();

        return response()->json(['data' => Survey::whereIn('id', $ids)->whereIn('status', ['open', 'closed'])->orderByDesc('id')->get()
            ->map(fn (Survey $s) => ['id' => $s->id, 'title' => $s->title, 'description' => $s->description, 'status' => $s->status, 'anonymous' => $s->anonymous, 'responded' => in_array($s->id, $done, true)])->values()]);
    }

    public function show(int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        $this->assertTarget($s);

        return response()->json([
            'id' => $s->id, 'title' => $s->title, 'description' => $s->description, 'status' => $s->status, 'anonymous' => $s->anonymous,
            'questions' => $s->questions, 'responded' => SurveyResponse::where('survey_id', $s->id)->where('respondent_key', $this->key($s->id))->exists(),
        ]);
    }

    public function respond(Request $request, int $id): JsonResponse
    {
        $s = Survey::findOrFail($id);
        $this->assertTarget($s);
        abort_unless($s->status === 'open' && (! $s->closes_at || $s->closes_at->isFuture()), 422, 'این نظرسنجی بسته شده است.');

        $input = $request->validate(['answers' => ['required', 'array']])['answers'];
        $clean = [];
        foreach ($s->questions as $q) {
            $a = $input[$q['id']] ?? null;
            $empty = $a === null || $a === '';
            if ($empty) {
                if (! empty($q['required'])) {
                    throw ValidationException::withMessages(['answers' => ['به همه سؤال‌های الزامی پاسخ دهید.']]);
                }

                continue;
            }
            $clean[$q['id']] = match ($q['type']) {
                'rating' => (is_numeric($a) && $a >= 1 && $a <= 5) ? (int) $a : $this->bad(),
                'choice' => (is_numeric($a) && isset($q['options'][(int) $a])) ? (int) $a : $this->bad(),
                'yesno' => is_bool($a) ? $a : $this->bad(),
                default => mb_substr(trim((string) $a), 0, 2000),
            };
        }

        $key = $this->key($s->id);
        if (SurveyResponse::where('survey_id', $s->id)->where('respondent_key', $key)->exists()) {
            throw ValidationException::withMessages(['answers' => ['شما قبلاً در این نظرسنجی شرکت کرده‌اید.']]);
        }

        $r = new SurveyResponse();
        $r->survey_id = $s->id;
        $r->respondent_key = $key;
        $r->user_id = $s->anonymous ? null : Auth::id();
        $r->answers = $clean;
        $r->save();

        return response()->json(['ok' => true], 201);
    }

    // ---------- ابزارها ----------
    private function key(int $surveyId): string
    {
        return hash('sha256', $surveyId.'|'.Auth::id().'|'.config('app.key'));
    }

    private function assertTarget(Survey $s): void
    {
        abort_unless(DB::table('comm_survey_targets')->where('survey_id', $s->id)->where('user_id', Auth::id())->exists(), 403, 'این نظرسنجی برای شما تعریف نشده است.');
    }

    private function bad(): never
    {
        throw ValidationException::withMessages(['answers' => ['پاسخ یکی از سؤال‌ها نامعتبر است.']]);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'audience' => ['required', 'array'],
            'audience.type' => ['required', Rule::in(['school', 'grade', 'classroom', 'students', 'staff'])],
            'anonymous' => ['nullable', 'boolean'],
            'closes_at' => ['nullable', 'date', 'after:now'],
            'questions' => ['required', 'array', 'min:1', 'max:30'],
            'questions.*.type' => ['required', Rule::in(['rating', 'choice', 'yesno', 'text'])],
            'questions.*.text' => ['required', 'string', 'max:500'],
            'questions.*.options' => ['nullable', 'array', 'max:8'],
            'questions.*.options.*' => ['string', 'max:150'],
            'questions.*.required' => ['nullable', 'boolean'],
        ]);

        $questions = [];
        foreach (array_values($d['questions']) as $i => $q) {
            if ($q['type'] === 'choice') {
                $opts = array_values(array_filter(array_map('trim', $q['options'] ?? []), fn ($o) => $o !== ''));
                if (count($opts) < 2) {
                    throw ValidationException::withMessages(['questions' => ['هر سؤال چندگزینه‌ای باید حداقل دو گزینه داشته باشد.']]);
                }
            }
            $questions[] = ['id' => 'q'.($i + 1), 'type' => $q['type'], 'text' => trim($q['text']), 'options' => $q['type'] === 'choice' ? $opts : [], 'required' => (bool) ($q['required'] ?? false)];
        }

        $aud = $d['audience'];
        $d['audience'] = ['type' => $aud['type'], 'grade_id' => $aud['grade_id'] ?? null, 'classroom_id' => $aud['classroom_id'] ?? null,
            'student_ids' => $aud['student_ids'] ?? [], 'who' => array_values(array_intersect($aud['who'] ?? ['guardians'], ['students', 'guardians', 'staff']))];
        $d['questions'] = $questions;
        $d['anonymous'] = (bool) ($d['anonymous'] ?? false);

        return $d;
    }
}
