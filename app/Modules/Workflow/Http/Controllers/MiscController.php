<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Workflow\Models\Attachment;
use App\Modules\Workflow\Models\Correspondence;
use App\Modules\Workflow\Models\Document;
use App\Modules\Workflow\Models\Meeting;
use App\Modules\Workflow\Models\Permit;
use App\Modules\Workflow\Models\Submission;
use App\Modules\Workflow\Models\Task;
use App\Support\Digits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** کارتابل (خلاصه)، فهرست افراد، تاریخچه و جست‌وجوی یکپارچه */
class MiscController extends Controller
{
    public function home(Request $request): JsonResponse
    {
        $u = $request->user();
        $roles = $u->getRoleNames()->all() ?: ['__none__'];
        $inbox = Submission::with(['form:id,title', 'requester:id,name'])->where('status', 'pending')->where('requested_by', '<>', $u->id)
            ->whereHas('steps', fn ($s) => $s->where('status', 'pending')->whereColumn('wf_steps.seq', 'wf_submissions.current_seq')->where(fn ($w) => $w->where('approver_user_id', $u->id)->orWhereIn('approver_role', $roles)))
            ->orderBy('id')->limit(10)->get(['id', 'number', 'title', 'form_id', 'requested_by', 'created_at']);

        return response()->json([
            'inbox' => $inbox,
            'my_requests' => Submission::where('requested_by', $u->id)->orderByDesc('id')->limit(5)->get(['id', 'number', 'title', 'status', 'created_at']),
            'tasks' => Task::where('assignee_id', $u->id)->where('status', '!=', 'done')->orderBy('due_date')->limit(8)->get(['id', 'title', 'due_date', 'priority', 'status']),
            'meetings' => Meeting::whereHas('attendees', fn ($a) => $a->where('user_id', $u->id))->where('status', 'planned')->where('scheduled_at', '>=', now())->orderBy('scheduled_at')->limit(5)->get(['id', 'title', 'scheduled_at', 'location']),
            'overdue_tasks' => Task::where('assignee_id', $u->id)->where('status', '!=', 'done')->whereDate('due_date', '<', now()->toDateString())->count(),
        ]);
    }

    public function people(Request $request): JsonResponse
    {
        $rows = User::query()->where('school_id', $request->user()->school_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => $rows, 'roles' => \Spatie\Permission\Models\Role::query()->whereNotIn('name', ['super-admin', 'student', 'guardian'])->orderBy('name')->pluck('name')]);
    }

    public function history(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'string', 'max:30'], 'id' => ['required', 'integer']]);
        $rows = DB::table('wf_history as h')->leftJoin('users as u', 'u.id', '=', 'h.user_id')->where('h.subject_type', $d['type'])->where('h.subject_id', $d['id'])
            ->when($request->user()->school_id, fn ($q) => $q->where('h.school_id', $request->user()->school_id))->orderByDesc('h.id')->limit(100)->get(['h.id', 'h.action', 'h.summary', 'h.created_at', 'u.name as user_name']);

        return response()->json(['data' => $rows]);
    }

    public function search(Request $request): JsonResponse
    {
        $u = $request->user();
        $q = trim(Digits::toLatin((string) $request->input('q', '')));
        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
        $staff = $u->canAny(['workflow.view', 'workflow.manage']);
        $manage = $u->can('workflow.manage');
        $groups = [];

        $sub = Submission::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('number', 'like', $like));
        if (! $staff) {
            $sub->where('requested_by', $u->id);
        }
        $groups[] = ['key' => 'submissions', 'label' => 'درخواست‌ها', 'items' => $sub->limit(8)->get(['id', 'number', 'title'])->map(fn ($s) => ['title' => $s->title, 'sub' => $s->number, 'link' => '/workflow/requests'])];

        if ($staff) {
            $letters = Correspondence::where(fn ($w) => $w->where('subject', 'like', $like)->orWhere('number', 'like', $like)->orWhere('party', 'like', $like)->orWhere('body', 'like', $like));
            $docs = Document::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('number', 'like', $like)->orWhere('content', 'like', $like));
            if (! $manage) {
                $letters->where('is_confidential', false);
                $docs->where('is_confidential', false);
            }
            $groups[] = ['key' => 'letters', 'label' => 'نامه‌ها', 'items' => $letters->limit(8)->get(['id', 'number', 'subject'])->map(fn ($c) => ['title' => $c->subject, 'sub' => $c->number, 'link' => '/workflow/letters'])];
            $groups[] = ['key' => 'documents', 'label' => 'آرشیو اسناد', 'items' => $docs->limit(8)->get(['id', 'number', 'title'])->map(fn ($d) => ['title' => $d->title, 'sub' => $d->number, 'link' => '/workflow/archive'])];
            $groups[] = ['key' => 'meetings', 'label' => 'جلسات', 'items' => Meeting::where(fn ($w) => $w->where('title', 'like', $like)->orWhere('agenda', 'like', $like)->orWhere('minutes', 'like', $like))->limit(8)->get(['id', 'title'])->map(fn ($m) => ['title' => $m->title, 'sub' => null, 'link' => '/workflow/meetings'])];
        }

        return response()->json(['groups' => array_values(array_filter($groups, fn ($g) => count($g['items'])))]);
    }
}
