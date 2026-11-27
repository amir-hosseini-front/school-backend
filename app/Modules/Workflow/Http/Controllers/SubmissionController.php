<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workflow\Models\Form;
use App\Modules\Workflow\Models\Step;
use App\Modules\Workflow\Models\Submission;
use App\Modules\Workflow\Support\Engine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** درخواست‌ها و کارتابل تأیید */
class SubmissionController extends Controller
{
    private function mineAsApprover($q, $user): void
    {
        $roles = $user->getRoleNames()->all() ?: ['__none__'];
        $q->where('status', 'pending')->where('requested_by', '<>', $user->id)->whereHas('steps', fn ($s) => $s->where('status', 'pending')->whereColumn('wf_steps.seq', 'wf_submissions.current_seq')
            ->where(fn ($w) => $w->where('approver_user_id', $user->id)->orWhereIn('approver_role', $roles)));
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $request->input('scope', 'mine');
        $q = Submission::with(['form:id,title,kind', 'requester:id,name'])->orderByDesc('id');
        match ($scope) {
            'inbox' => $this->mineAsApprover($q, $user),
            'done' => $q->whereHas('steps', fn ($s) => $s->where('decided_by', $user->id)),
            'all' => abort_unless($user->canAny(['workflow.view', 'workflow.manage']), 403),
            default => $q->where('requested_by', $user->id),
        };
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }
        $page = $q->paginate(min(100, max(5, (int) $request->input('per_page', 20))));
        $page->getCollection()->transform(fn ($s) => $s->makeHidden(['form_snapshot']));

        return response()->json($page);
    }

    public function counts(Request $request): JsonResponse
    {
        $user = $request->user();
        $inbox = Submission::query();
        $this->mineAsApprover($inbox, $user);

        return response()->json(['inbox' => $inbox->count(), 'mine_pending' => Submission::where('requested_by', $user->id)->where('status', 'pending')->count()]);
    }

    private function visible(Submission $s, $user): bool
    {
        if ($s->requested_by === $user->id || $user->canAny(['workflow.view', 'workflow.manage'])) {
            return true;
        }
        $roles = $user->getRoleNames()->all();

        return $s->steps->contains(fn ($st) => $st->approver_user_id === $user->id || in_array($st->approver_role, $roles, true));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $s = Submission::with(['steps.decider:id,name', 'form:id,title,kind', 'requester:id,name'])->findOrFail($id);
        abort_unless($this->visible($s, $request->user()), 403);

        return response()->json($s->toArray() + ['actionable_step' => $s->steps->first(fn ($st) => Engine::canAct($s, $st, $request->user()))?->id]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['form_id' => ['required', 'integer', 'exists:wf_forms,id'], 'data' => ['required', 'array'], 'title' => ['nullable', 'string', 'max:200']]);
        $form = Form::with('flow')->findOrFail($d['form_id']);

        return response()->json(Engine::start($form, $d['data'], $request->user(), $d['title'] ?? null), 201);
    }

    public function decide(Request $request, int $id, int $stepId): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'password' => ['nullable', 'string'], 'note' => ['nullable', 'string', 'max:500']]);
        $s = Submission::with('steps')->findOrFail($id);
        $step = Step::where('submission_id', $s->id)->findOrFail($stepId);

        return response()->json(Engine::decide($s, $step, $request->user(), $d['decision'], $d['password'] ?? null, $d['note'] ?? null));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        Engine::cancel(Submission::findOrFail($id), $request->user());

        return response()->json(null, 204);
    }
}
