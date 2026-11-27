<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Workflow\Models\Task;
use App\Modules\Workflow\Support\History;
use App\Modules\Workflow\Support\WorkflowNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** وظایف: هر کاربر برای خودش می‌سازد؛ مدیر برای هر کس. فقط مسئول (یا مدیر) وضعیت را عوض می‌کند. */
class TaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $u = $request->user();
        $q = Task::with(['assignee:id,name', 'creator:id,name'])->orderByRaw("CASE status WHEN 'done' THEN 1 ELSE 0 END")->orderBy('due_date')->orderByDesc('id');
        match ($request->input('scope', 'mine')) {
            'created' => $q->where('created_by', $u->id),
            'all' => abort_unless($u->canAny(['workflow.view', 'workflow.manage']), 403),
            default => $q->where('assignee_id', $u->id),
        };
        foreach (['status', 'priority'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->input($k));
            }
        }
        if ($request->boolean('overdue')) {
            $q->where('status', '!=', 'done')->whereDate('due_date', '<', now()->toDateString());
        }

        return response()->json($q->paginate(min(100, max(5, (int) $request->input('per_page', 30)))));
    }

    public function store(Request $request): JsonResponse
    {
        $u = $request->user();
        $d = $request->validate(['title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'], 'assignee_id' => ['nullable', 'integer', 'exists:users,id'], 'due_date' => ['nullable', 'date'], 'priority' => ['nullable', 'in:low,normal,high']]);
        $assignee = $d['assignee_id'] ?? $u->id;
        abort_if($assignee !== $u->id && ! $u->can('workflow.manage'), 403, 'فقط مدیر می‌تواند وظیفه را به دیگران بسپارد.');
        abort_unless(User::whereKey($assignee)->where('school_id', $u->school_id)->exists() || ! $u->school_id, 422, 'کاربر انتخاب‌شده در این مدرسه نیست.');

        $t = Task::create(['title' => $d['title'], 'description' => $d['description'] ?? null, 'assignee_id' => $assignee, 'created_by' => $u->id, 'due_date' => $d['due_date'] ?? null, 'priority' => $d['priority'] ?? 'normal', 'status' => 'open']);
        History::log('task_created', 'task', $t->id, $t->title);
        if ($assignee !== $u->id) {
            WorkflowNotifier::users($t->school_id, [$assignee], 'وظیفهٔ جدید', $t->title, '/workflow/tasks');
        }

        return response()->json($t->load('assignee:id,name'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $u = $request->user();
        $t = Task::findOrFail($id);
        $isManager = $u->can('workflow.manage');
        abort_unless($isManager || $t->assignee_id === $u->id || $t->created_by === $u->id, 403);

        $d = $request->validate(['status' => ['nullable', 'in:open,doing,done'], 'title' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'], 'due_date' => ['nullable', 'date'], 'priority' => ['nullable', 'in:low,normal,high']]);
        if (! $isManager && $t->created_by !== $u->id) {
            $d = array_intersect_key($d, ['status' => 1]); // مسئول فقط وضعیت را عوض می‌کند
        }
        if (isset($d['status'])) {
            $d['completed_at'] = $d['status'] === 'done' ? now() : null;
        }
        $t->update($d);
        History::log('task_updated', 'task', $t->id, $t->title.' → '.$t->status);

        return response()->json($t->fresh(['assignee:id,name', 'creator:id,name']));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $t = Task::findOrFail($id);
        abort_unless($request->user()->can('workflow.manage') || $t->created_by === $request->user()->id, 403);
        $t->delete();
        History::log('task_deleted', 'task', $id, $t->title);

        return response()->json(null, 204);
    }
}
