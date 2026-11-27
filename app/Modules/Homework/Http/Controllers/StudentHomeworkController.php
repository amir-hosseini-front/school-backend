<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkFile;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\Homework\Support\HomeworkAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** پنل دانش‌آموز: فهرست و تقویم تکالیف، ارسال پاسخ متنی/فایل/چندگزینه‌ای */
class StudentHomeworkController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $student = HomeworkAccess::requireStudent();
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $from = $d['from'] ?? now()->subDays(30)->toDateString();
        $to = $d['to'] ?? now()->addDays(60)->toDateString();

        $items = $this->visible($student->id, $student->classroomIds())
            ->with(['subject:id,name', 'staff:id,first_name,last_name'])
            ->whereDate('due_at', '>=', $from)->whereDate('due_at', '<=', $to)
            ->orderBy('due_at')->limit(300)->get();

        $subs = HomeworkSubmission::where('student_id', $student->id)->whereIn('homework_id', $items->pluck('id'))->get()->keyBy('homework_id');

        $rows = $items->map(function (Homework $h) use ($subs) {
            $sub = $subs->get($h->id);
            $state = HomeworkAccess::state($h, $sub);

            return [
                'id' => $h->id,
                'title' => $h->title,
                'kind' => $h->kind,
                'subject' => $h->subject?->name,
                'teacher' => $h->staff?->full_name,
                'assigned_on' => $h->assigned_on?->format('Y-m-d'),
                'due_at' => HomeworkAccess::deadline($h, $sub)->toIso8601String(),
                'max_score' => $h->max_score,
                'state' => $state,
                'score' => $sub?->status === 'reviewed' ? $sub->score : null,
                'is_late' => (bool) $sub?->is_late,
            ];
        })->values();

        $pending = $rows->whereIn('state', ['not_done', 'overdue', 'needs_revision'])->count();

        return response()->json(['data' => $rows, 'summary' => ['pending' => $pending, 'total' => $rows->count()]]);
    }

    public function show(int $id): JsonResponse
    {
        $student = HomeworkAccess::requireStudent();
        $hw = $this->findTargeted($id, $student->id)->load(['subject:id,name', 'staff:id,first_name,last_name', 'questions']);
        $sub = HomeworkSubmission::where('homework_id', $hw->id)->where('student_id', $student->id)->first();

        return response()->json($this->payload($hw, $sub));
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        $student = HomeworkAccess::requireStudent();
        $hw = $this->findTargeted($id, $student->id)->load('questions');
        $sub = HomeworkSubmission::firstOrNew(['homework_id' => $hw->id, 'student_id' => $student->id]);

        $state = HomeworkAccess::submitState($hw, $sub->exists ? $sub : null);
        abort_unless($state['open'], 422, $state['reason'] ?? 'ارسال ممکن نیست.');

        $d = $request->validate([
            'answer_text' => ['nullable', 'string', 'max:20000'],
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'integer', 'min:0', 'max:5'],
        ]);

        $now = now();
        $fill = [
            'status' => 'submitted',
            'attempts' => $sub->attempts + 1,
            'submitted_at' => $now,
            'is_late' => $now->gt($hw->due_at),
            'feedback' => $sub->status === 'needs_revision' ? $sub->feedback : null,
        ];

        if ($hw->kind === 'quiz') {
            $answers = $d['answers'] ?? [];
            $score = 0.0;
            foreach ($hw->questions as $q) {
                if (! array_key_exists($q->id, $answers) || $answers[$q->id] === null) {
                    throw ValidationException::withMessages(['answers' => ['به همه سؤال‌ها پاسخ دهید.']]);
                }
                if ((int) $answers[$q->id] === (int) $q->correct_index) {
                    $score += $q->points;
                }
            }
            // تصحیح خودکار چندگزینه‌ای
            $fill += ['answers' => $answers, 'auto_score' => $score, 'score' => $score];
            $fill['status'] = 'reviewed';
            $fill['reviewed_at'] = $now;
        } else {
            $hasFiles = $sub->exists && HomeworkFile::where('owner_type', 'submission')->where('owner_id', $sub->id)->exists();
            if (blank($d['answer_text'] ?? null) && ! $hasFiles) {
                throw ValidationException::withMessages(['answer_text' => ['پاسخ متنی بنویسید یا دست‌کم یک فایل (یا عکس) پیوست کنید.']]);
            }
            $fill['answer_text'] = $d['answer_text'] ?? null;
            $fill['score'] = null;
        }

        $sub->forceFill($fill)->save();

        return response()->json($this->payload($hw->fresh(['subject:id,name', 'staff:id,first_name,last_name', 'questions']), $sub->fresh()));
    }

    // ---------- ابزارها ----------

    private function visible(int $studentId, array $classroomIds)
    {
        return Homework::query()->where(function ($w) use ($studentId, $classroomIds) {
            $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classroomIds))
                ->orWhereIn('id', DB::table('homework_students')->where('student_id', $studentId)->select('homework_id'));
        });
    }

    private function findTargeted(int $id, int $studentId): Homework
    {
        $hw = Homework::findOrFail($id);
        abort_unless(HomeworkAccess::targetsStudent($hw, $studentId), 403, 'این تکلیف برای شما تعریف نشده است.');

        return $hw;
    }

    private function payload(Homework $hw, ?HomeworkSubmission $sub): array
    {
        $state = HomeworkAccess::submitState($hw, $sub);

        return [
            'homework' => [
                'id' => $hw->id,
                'title' => $hw->title,
                'description' => $hw->description,
                'kind' => $hw->kind,
                'subject' => $hw->subject?->name,
                'teacher' => $hw->staff?->full_name,
                'assigned_on' => $hw->assigned_on?->format('Y-m-d'),
                'due_at' => $hw->due_at->toIso8601String(),
                'deadline' => HomeworkAccess::deadline($hw, $sub)->toIso8601String(),
                'max_score' => $hw->max_score,
                'allow_resubmit' => $hw->allow_resubmit,
                // پاسخ صحیح هرگز برای دانش‌آموز ارسال نمی‌شود
                'questions' => $hw->questions->map(fn ($q) => ['id' => $q->id, 'text' => $q->text, 'options' => $q->options, 'points' => $q->points])->values(),
            ],
            'files' => HomeworkFile::where('owner_type', 'homework')->where('owner_id', $hw->id)->orderBy('id')->get(),
            'submission' => $sub?->exists ? [
                'status' => $sub->status,
                'answer_text' => $sub->answer_text,
                'answers' => $sub->answers,
                'attempts' => $sub->attempts,
                'submitted_at' => $sub->submitted_at?->toIso8601String(),
                'is_late' => $sub->is_late,
                'score' => $sub->status === 'reviewed' ? $sub->score : null,
                'feedback' => in_array($sub->status, ['reviewed', 'needs_revision'], true) ? $sub->feedback : null,
                'files' => HomeworkFile::where('owner_type', 'submission')->where('owner_id', $sub->id)->orderBy('id')->get(),
            ] : null,
            'state' => HomeworkAccess::state($hw, $sub?->exists ? $sub : null),
            'can_submit' => $state['open'],
            'closed_reason' => $state['reason'],
        ];
    }
}
