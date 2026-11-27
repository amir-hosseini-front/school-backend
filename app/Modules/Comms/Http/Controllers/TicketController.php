<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Comms\Models\Ticket;
use App\Modules\Comms\Models\TicketMessage;
use App\Modules\Comms\Support\Actor;
use App\Modules\Staff\Models\Staff;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** تیکت و پیگیری درخواست والدین/دانش‌آموزان */
class TicketController extends Controller
{
    private const CATEGORIES = ['academic', 'financial', 'attendance', 'technical', 'other'];

    public function index(Request $request): JsonResponse
    {
        $actor = Actor::current();
        $q = Ticket::query();
        if (! $actor->manager) {
            $q->where('created_by', Auth::id());
        }
        foreach (['status', 'category', 'priority'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($actor->manager && $request->boolean('mine')) {
            $q->where('assigned_to', Auth::id());
        }
        if ($request->filled('q')) {
            $q->where('subject', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%');
        }

        $page = $q->orderByRaw("CASE status WHEN 'closed' THEN 1 ELSE 0 END")->orderByDesc('last_activity_at')->paginate(20);
        $names = User::whereIn('id', $page->getCollection()->pluck('created_by')->merge($page->getCollection()->pluck('assigned_to'))->filter()->unique())->pluck('name', 'id');
        $page->getCollection()->transform(fn (Ticket $t) => $t->toArray() + ['creator_name' => $names[$t->created_by] ?? null, 'assignee_name' => $t->assigned_to ? ($names[$t->assigned_to] ?? null) : null]);

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $actor = Actor::current();
        $t = $this->accessible($id, $actor);
        $messages = TicketMessage::where('ticket_id', $t->id)->when(! $actor->manager, fn ($q) => $q->where('is_internal', false))->orderBy('id')->get();
        $names = User::whereIn('id', $messages->pluck('user_id')->push($t->created_by)->push($t->assigned_to)->filter()->unique())->pluck('name', 'id');

        return response()->json([
            'ticket' => $t->toArray() + ['creator_name' => $names[$t->created_by] ?? null, 'assignee_name' => $t->assigned_to ? ($names[$t->assigned_to] ?? null) : null],
            'messages' => $messages->map(fn ($m) => ['id' => $m->id, 'body' => $m->body, 'is_internal' => $m->is_internal, 'created_at' => $m->created_at,
                'user_name' => $names[$m->user_id] ?? '—', 'mine' => (int) $m->user_id === (int) Auth::id()])->values(),
            'assignable' => $actor->manager
                ? Staff::whereNotNull('user_id')->where('status', 'active')->get()->map(fn ($s) => ['user_id' => $s->user_id, 'name' => $s->full_name])->values()
                : [],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $actor = Actor::current();
        $d = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high'])],
            'student_id' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        if (! empty($d['student_id']) && ! $actor->manager) {
            abort_unless($actor->myStudents()->contains('id', (int) $d['student_id']), 403, 'این دانش‌آموز از فرزندان شما نیست.');
        }

        $t = new Ticket();
        $t->fill(['subject' => $d['subject'], 'category' => $d['category'], 'priority' => $d['priority'] ?? 'normal', 'status' => 'open']);
        $t->student_id = $d['student_id'] ?? null;
        $t->created_by = Auth::id();
        $t->last_activity_at = now();
        $t->save();
        $this->addMessage($t, $d['body'], false);

        return response()->json($t, 201);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $actor = Actor::current();
        $t = $this->accessible($id, $actor);
        $d = $request->validate(['body' => ['required', 'string', 'max:5000'], 'is_internal' => ['nullable', 'boolean'], 'status' => ['nullable', Rule::in(['open', 'in_progress', 'answered', 'closed'])]]);

        abort_if($t->status === 'closed' && ! $actor->manager, 422, 'این تیکت بسته شده است.');
        $internal = $actor->manager && ! empty($d['is_internal']);
        $this->addMessage($t, $d['body'], $internal);

        if ($actor->manager) {
            if (! $internal) {
                $t->status = $d['status'] ?? 'answered';
            } elseif (! empty($d['status'])) {
                $t->status = $d['status'];
            }
        } else {
            $t->status = 'open'; // پاسخ ولی، تیکت پاسخ‌داده‌شده را دوباره باز می‌کند
        }
        $t->closed_at = $t->status === 'closed' ? now() : null;
        $t->last_activity_at = now();
        $t->save();

        return response()->json($t, 201);
    }

    /** تغییر وضعیت/اولویت/ارجاع (مدیر)؛ سازنده می‌تواند تیکت خودش را ببندد */
    public function update(Request $request, int $id): JsonResponse
    {
        $actor = Actor::current();
        $t = $this->accessible($id, $actor);
        $d = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'in_progress', 'answered', 'closed'])],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high'])],
            'assigned_to' => ['nullable', 'integer'],
        ]);

        if (! $actor->manager) {
            abort_unless(($d['status'] ?? null) === 'closed' && count(array_filter($d)) === 1, 403, 'فقط می‌توانید تیکت خود را ببندید.');
        }
        if (isset($d['status'])) {
            $t->status = $d['status'];
            $t->closed_at = $d['status'] === 'closed' ? now() : null;
        }
        if (isset($d['priority'])) {
            $t->priority = $d['priority'];
        }
        if ($actor->manager && array_key_exists('assigned_to', $d)) {
            $t->assigned_to = $d['assigned_to'] && Staff::where('user_id', $d['assigned_to'])->exists() ? $d['assigned_to'] : null;
            if ($t->assigned_to && $t->status === 'open') {
                $t->status = 'in_progress';
            }
        }
        $t->last_activity_at = now();
        $t->save();

        return response()->json($t);
    }

    private function accessible(int $id, Actor $actor): Ticket
    {
        $t = Ticket::findOrFail($id);
        abort_unless($actor->manager || (int) $t->created_by === (int) Auth::id(), 403);

        return $t;
    }

    private function addMessage(Ticket $t, string $body, bool $internal): void
    {
        $m = new TicketMessage();
        $m->ticket_id = $t->id;
        $m->user_id = Auth::id();
        $m->body = $body;
        $m->is_internal = $internal;
        $m->save();
    }
}
