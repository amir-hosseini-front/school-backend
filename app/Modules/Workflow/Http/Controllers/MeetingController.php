<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workflow\Models\Attendee;
use App\Modules\Workflow\Models\Meeting;
use App\Modules\Workflow\Models\Task;
use App\Modules\Workflow\Support\History;
use App\Modules\Workflow\Support\Signature;
use App\Modules\Workflow\Support\WorkflowNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** جلسات، صورت‌جلسه، حضور، مصوبات (به‌صورت وظیفه) و امضای شرکت‌کنندگان */
class MeetingController extends Controller
{
    private function canEdit(Meeting $m, $u): bool
    {
        return $m->status !== 'finalized' && ($u->can('workflow.manage') || in_array($u->id, [$m->chair_id, $m->secretary_id, $m->created_by], true));
    }

    public function index(Request $request): JsonResponse
    {
        $u = $request->user();
        $q = Meeting::with(['chair:id,name', 'secretary:id,name'])->withCount('attendees')->orderByDesc('scheduled_at');
        if (! $u->canAny(['workflow.view', 'workflow.manage'])) {
            $q->where(fn ($w) => $w->where('created_by', $u->id)->orWhereHas('attendees', fn ($a) => $a->where('user_id', $u->id)));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }

        return response()->json($q->paginate(min(100, max(5, (int) $request->input('per_page', 20)))));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $m = Meeting::with(['attendees.user:id,name', 'chair:id,name', 'secretary:id,name'])->findOrFail($id);
        $u = $request->user();
        abort_unless($u->canAny(['workflow.view', 'workflow.manage']) || $m->created_by === $u->id || $m->attendees->contains('user_id', $u->id), 403);
        $resolutions = Task::with('assignee:id,name')->where('meeting_id', $m->id)->get();

        return response()->json($m->toArray() + ['resolutions' => $resolutions, 'can_edit' => $this->canEdit($m, $u), 'my_attendance' => $m->attendees->firstWhere('user_id', $u->id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['title' => ['required', 'string', 'max:200'], 'scheduled_at' => ['required', 'date'], 'location' => ['nullable', 'string', 'max:150'], 'agenda' => ['nullable', 'string', 'max:5000'],
            'chair_id' => ['nullable', 'integer', 'exists:users,id'], 'secretary_id' => ['nullable', 'integer', 'exists:users,id'], 'attendees' => ['nullable', 'array', 'max:60'], 'attendees.*' => ['integer', 'exists:users,id']]);
        $m = DB::transaction(function () use ($d, $request) {
            $m = Meeting::create(collect($d)->except('attendees')->all() + ['created_by' => $request->user()->id, 'status' => 'planned']);
            foreach (array_unique($d['attendees'] ?? []) as $uid) {
                Attendee::create(['meeting_id' => $m->id, 'user_id' => $uid]);
            }

            return $m;
        });
        History::log('meeting_created', 'meeting', $m->id, $m->title);
        WorkflowNotifier::users($m->school_id, array_unique($d['attendees'] ?? []), 'دعوت به جلسه', $m->title.' — '.$m->scheduled_at->format('Y/m/d H:i'), '/workflow/meetings');

        return response()->json($m, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $m = Meeting::findOrFail($id);
        abort_unless($this->canEdit($m, $request->user()), 403, 'این جلسه قابل ویرایش نیست.');
        $d = $request->validate(['title' => ['nullable', 'string', 'max:200'], 'scheduled_at' => ['nullable', 'date'], 'location' => ['nullable', 'string', 'max:150'], 'agenda' => ['nullable', 'string', 'max:5000'],
            'minutes' => ['nullable', 'string', 'max:30000'], 'status' => ['nullable', 'in:planned,held,cancelled'], 'chair_id' => ['nullable', 'integer', 'exists:users,id'], 'secretary_id' => ['nullable', 'integer', 'exists:users,id'],
            'attendees' => ['nullable', 'array', 'max:60'], 'attendees.*' => ['integer', 'exists:users,id']]);
        DB::transaction(function () use ($m, $d) {
            $m->update(collect($d)->except('attendees')->all());
            if (array_key_exists('attendees', $d)) {
                $keep = array_unique($d['attendees'] ?? []);
                Attendee::where('meeting_id', $m->id)->whereNotIn('user_id', $keep ?: [0])->delete();
                foreach ($keep as $uid) {
                    Attendee::firstOrCreate(['meeting_id' => $m->id, 'user_id' => $uid]);
                }
            }
        });
        History::log('meeting_updated', 'meeting', $m->id, $m->title);

        return $this->show($request, $m->id);
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $m = Meeting::findOrFail($id);
        abort_unless($this->canEdit($m, $request->user()), 403);
        $d = $request->validate(['present' => ['present', 'array'], 'present.*' => ['integer']]);
        Attendee::where('meeting_id', $m->id)->update(['present' => false]);
        Attendee::where('meeting_id', $m->id)->whereIn('user_id', $d['present'])->update(['present' => true]);

        return response()->json(['updated' => count($d['present'])]);
    }

    /** مصوبه = وظیفه‌ای که به جلسه وصل است */
    public function addResolution(Request $request, int $id): JsonResponse
    {
        $m = Meeting::findOrFail($id);
        abort_unless($this->canEdit($m, $request->user()), 403);
        $d = $request->validate(['title' => ['required', 'string', 'max:200'], 'assignee_id' => ['required', 'integer', 'exists:users,id'], 'due_date' => ['nullable', 'date']]);
        $t = Task::create($d + ['description' => 'مصوبهٔ جلسه: '.$m->title, 'created_by' => $request->user()->id, 'meeting_id' => $m->id, 'priority' => 'normal', 'status' => 'open']);
        WorkflowNotifier::users($m->school_id, [$d['assignee_id']], 'مصوبهٔ جدید', $t->title, '/workflow/tasks');

        return response()->json($t->load('assignee:id,name'), 201);
    }

    /** نهایی‌کردن صورت‌جلسه: قفل و مهر؛ سپس حاضران امضا می‌کنند */
    public function finalize(Request $request, int $id): JsonResponse
    {
        $m = Meeting::with('attendees')->findOrFail($id);
        $u = $request->user();
        abort_unless($this->canEdit($m, $u), 403);
        abort_if(! $m->minutes || mb_strlen(trim($m->minutes)) < 10, 422, 'ابتدا متن صورت‌جلسه را بنویسید.');
        abort_unless($m->attendees->where('present', true)->count() > 0, 422, 'حاضران جلسه را مشخص کنید.');
        Signature::confirm($u, $request->input('password'));

        $hash = Signature::make((string) $m->id, $m->agenda ?? '', $m->minutes, $m->attendees->where('present', true)->pluck('user_id')->sort()->implode(','));
        $m->update(['status' => 'finalized', 'minutes_hash' => $hash, 'finalized_at' => now()]);
        History::log('minutes_finalized', 'meeting', $m->id, $m->title);
        WorkflowNotifier::users($m->school_id, $m->attendees->where('present', true)->pluck('user_id')->all(), 'صورت‌جلسه برای امضا آماده است', $m->title, '/workflow/meetings');

        return $this->show($request, $m->id);
    }

    public function sign(Request $request, int $id): JsonResponse
    {
        $m = Meeting::findOrFail($id);
        $u = $request->user();
        abort_unless($m->status === 'finalized', 422, 'صورت‌جلسه هنوز نهایی نشده است.');
        $a = Attendee::where('meeting_id', $m->id)->where('user_id', $u->id)->where('present', true)->first();
        abort_unless($a, 403, 'شما در فهرست حاضران این جلسه نیستید.');
        abort_if($a->signed_at, 422, 'قبلاً امضا کرده‌اید.');
        Signature::confirm($u, $request->input('password'));
        $a->update(['signed_at' => now(), 'signature' => Signature::make((string) $m->id, (string) $m->minutes_hash, (string) $u->id, now()->toIso8601String())]);
        History::log('minutes_signed', 'meeting', $m->id, $u->name);

        return $this->show($request, $m->id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $m = Meeting::findOrFail($id);
        abort_if($m->status === 'finalized', 422, 'صورت‌جلسهٔ نهایی‌شده حذف نمی‌شود.');
        abort_unless($request->user()->can('workflow.manage') || $m->created_by === $request->user()->id, 403);
        $m->delete();

        return response()->json(null, 204);
    }
}
