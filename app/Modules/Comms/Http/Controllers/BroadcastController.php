<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comms\Models\Broadcast;
use App\Modules\Comms\Models\Delivery;
use App\Modules\Comms\Models\Template;
use App\Modules\Comms\Support\Actor;
use App\Modules\Comms\Support\Audience;
use App\Modules\Comms\Support\Dispatcher;
use App\Modules\Comms\Support\Settings;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Students\Models\Student;
use App\Support\Notifications\NotificationOutbox;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** پیام گروهی، اطلاعیه رسمی و بخشنامه + تاریخچه و وضعیت ارسال */
class BroadcastController extends Controller
{
    public const KINDS = ['message', 'announcement', 'circular'];
    public const CATEGORIES = ['general', 'attendance', 'grades', 'homework', 'schedule', 'exam', 'fee', 'urgent', 'other'];

    public function meta(): JsonResponse
    {
        $actor = Actor::current();
        $year = AcademicYear::where('is_current', true)->first(['id']);
        $classIds = $actor->manager ? null : $actor->teacherClassroomIds();

        $classrooms = Classroom::query()->when($year, fn ($q) => $q->where('academic_year_id', $year->id))->where('is_active', true)
            ->when($classIds !== null, fn ($q) => $q->whereIn('id', $classIds ?: [0]))->orderBy('name')->get(['id', 'name', 'grade_id']);

        return response()->json([
            'is_manager' => $actor->manager,
            'kinds' => $actor->manager ? self::KINDS : ['message'],
            'categories' => $actor->manager ? self::CATEGORIES : array_values(array_diff(self::CATEGORIES, ['urgent'])),
            'classrooms' => $classrooms,
            'grades' => $actor->manager ? Grade::orderBy('sort_order')->orderBy('id')->get(['id', 'name']) : [],
            'templates' => Template::orderBy('name')->get(),
            'settings' => Settings::for((int) SchoolContext::id()),
        ]);
    }

    /** فهرست دانش‌آموزان یک کلاس برای انتخاب گیرنده (فقط کلاس‌های خود معلم) */
    public function roster(int $classroomId): JsonResponse
    {
        $actor = Actor::current();
        abort_unless($actor->manager || in_array($classroomId, $actor->teacherClassroomIds(), true), 403, 'این کلاس به شما تخصیص داده نشده است.');

        return response()->json(['data' => Student::inClassroom($classroomId)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path'])]);
    }

    /** تعداد و نمونه گیرنده‌ها پیش از ارسال */
    public function preview(Request $request): JsonResponse
    {
        $d = $request->validate(['audience' => ['required', 'array']]);
        $audience = $this->authorizedAudience(Actor::current(), $d['audience']);
        $list = Audience::resolve((int) SchoolContext::id(), $audience);

        $count = fn (string $t) => count(array_filter($list, fn ($r) => $r['type'] === $t));

        return response()->json([
            'total' => count($list), 'students' => $count('student'), 'guardians' => $count('guardian'), 'staff' => $count('staff'),
            'without_account' => count(array_filter($list, fn ($r) => ! $r['user_id'])),
            'without_mobile' => count(array_filter($list, fn ($r) => empty($r['mobile']))),
            'sample' => array_map(fn ($r) => ['type' => $r['type'], 'name' => $r['name']], array_slice($list, 0, 8)),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = Actor::current();
        $q = Broadcast::query()
            ->withCount([
                'deliveries as inapp_count' => fn ($w) => $w->where('channel', 'inapp')->where('status', 'sent'),
                'deliveries as read_count' => fn ($w) => $w->where('channel', 'inapp')->whereNotNull('read_at'),
                'deliveries as ack_count' => fn ($w) => $w->where('channel', 'inapp')->whereNotNull('acked_at'),
            ]);
        if (! $actor->manager) {
            $q->where('created_by', Auth::id());
        }
        foreach (['kind', 'category', 'status'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%';
            $q->where(fn ($w) => $w->where('title', 'like', $term)->orWhere('body', 'like', $term));
        }
        if ($request->filled('from')) {
            $q->whereDate('created_at', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('created_at', '<=', $request->query('to'));
        }

        return response()->json($q->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $actor = Actor::current();

        $d = $request->validate([
            'kind' => ['required', Rule::in(self::KINDS)],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'array'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(['inapp', 'sms', 'email'])],
            'mode' => ['required', Rule::in(['send', 'schedule', 'draft'])],
            'scheduled_at' => ['nullable', 'date'],
            'requires_ack' => ['nullable', 'boolean'],
        ]);

        if (! $actor->manager && ($d['kind'] !== 'message' || $d['category'] === 'urgent')) {
            abort(403, 'ارسال اطلاعیه رسمی، بخشنامه و اعلان فوری فقط برای مدیر و معاون مجاز است.');
        }
        $audience = $this->authorizedAudience($actor, $d['audience']);

        $when = null;
        if ($d['mode'] === 'schedule') {
            $when = ! empty($d['scheduled_at']) ? Carbon::parse($d['scheduled_at']) : null;
            if (! $when || $when->lte(now()->addMinute())) {
                throw ValidationException::withMessages(['scheduled_at' => ['زمان ارسال باید در آینده باشد.']]);
            }
        }

        $b = new Broadcast();
        $b->fill([
            'kind' => $d['kind'], 'category' => $d['category'], 'title' => $d['title'], 'body' => $d['body'], 'audience' => $audience,
            'channels' => array_values(array_unique($d['channels'])), 'scheduled_at' => $when, 'requires_ack' => (bool) ($d['requires_ack'] ?? false),
            'status' => $d['mode'] === 'schedule' ? 'scheduled' : 'draft',
        ]);
        $b->created_by = Auth::id();
        $b->save();

        $sent = 0;
        if ($d['mode'] === 'send') {
            $sent = Dispatcher::send($b);
        }

        return response()->json(['broadcast' => $b->fresh(), 'recipients' => $sent], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $b = $this->own($id);

        $deliveries = Delivery::where('broadcast_id', $b->id)
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', $request->query('channel')))
            ->orderBy('recipient_name')->limit(1000)->get();

        $outbox = NotificationOutbox::whereIn('id', $deliveries->pluck('outbox_id')->filter())->get(['id', 'status', 'available_at', 'sent_at'])->keyBy('id');

        $rows = $deliveries->map(function (Delivery $d) use ($outbox) {
            $o = $d->outbox_id ? $outbox->get($d->outbox_id) : null;

            return [
                'id' => $d->id, 'recipient_type' => $d->recipient_type, 'recipient_name' => $d->recipient_name, 'channel' => $d->channel,
                'status' => $o?->status ?? $d->status, 'note' => $d->note, 'read_at' => $d->read_at, 'acked_at' => $d->acked_at,
                'available_at' => $o?->available_at, 'sent_at' => $o?->sent_at,
            ];
        })->values();

        $summary = [];
        foreach ($rows->groupBy('channel') as $ch => $list) {
            $summary[$ch] = $list->countBy('status')->all();
        }

        return response()->json([
            'broadcast' => $b,
            'summary' => $summary,
            'read' => $rows->where('channel', 'inapp')->whereNotNull('read_at')->count(),
            'acked' => $rows->where('channel', 'inapp')->whereNotNull('acked_at')->count(),
            'inapp' => $rows->where('channel', 'inapp')->where('status', 'sent')->count(),
            'deliveries' => $rows,
        ]);
    }

    public function sendNow(int $id): JsonResponse
    {
        $b = $this->own($id);
        abort_unless(in_array($b->status, ['draft', 'scheduled'], true), 422, 'این پیام قبلاً ارسال یا لغو شده است.');

        return response()->json(['recipients' => Dispatcher::send($b), 'broadcast' => $b->fresh()]);
    }

    public function cancel(int $id): JsonResponse
    {
        $b = $this->own($id);
        abort_unless(in_array($b->status, ['draft', 'scheduled'], true), 422, 'فقط پیام‌های ارسال‌نشده قابل لغو هستند.');
        $b->forceFill(['status' => 'cancelled'])->save();

        return response()->json($b);
    }

    private function own(int $id): Broadcast
    {
        $b = Broadcast::findOrFail($id);
        abort_unless(Actor::current()->manager || (int) $b->created_by === (int) Auth::id(), 403);

        return $b;
    }

    /** محدودیت ارتباط بر اساس نقش و کلاس: معلم فقط به کلاس‌ها و دانش‌آموزان خودش پیام می‌دهد */
    private function authorizedAudience(Actor $actor, array $spec): array
    {
        $type = $spec['type'] ?? null;
        abort_unless(in_array($type, ['school', 'grade', 'classroom', 'students', 'staff'], true), 422, 'نوع مخاطب نامعتبر است.');
        $who = array_values(array_intersect($spec['who'] ?? ['guardians'], ['students', 'guardians', 'staff']));
        if (! $who && $type !== 'staff') {
            throw ValidationException::withMessages(['audience' => ['حداقل یک گروه گیرنده (دانش‌آموز، ولی یا کارکنان) را انتخاب کنید.']]);
        }

        $clean = ['type' => $type, 'who' => $who];
        if ($type === 'grade') {
            $clean['grade_id'] = (int) ($spec['grade_id'] ?? 0);
        }
        if ($type === 'classroom') {
            $clean['classroom_id'] = (int) ($spec['classroom_id'] ?? 0);
        }
        if ($type === 'students') {
            $clean['student_ids'] = array_values(array_unique(array_map('intval', $spec['student_ids'] ?? [])));
            if (! $clean['student_ids']) {
                throw ValidationException::withMessages(['audience' => ['دست‌کم یک دانش‌آموز را انتخاب کنید.']]);
            }
        }

        if ($actor->manager) {
            return $clean;
        }

        // معلم
        abort_unless($actor->staff, 403, 'حساب شما به پرونده کارمندی متصل نیست.');
        abort_unless(in_array($type, ['classroom', 'students'], true) && ! in_array('staff', $who, true), 403, 'معلم فقط می‌تواند به دانش‌آموزان و والدین کلاس‌های خودش پیام بدهد.');
        $mine = $actor->teacherClassroomIds();
        if ($type === 'classroom') {
            abort_unless(in_array($clean['classroom_id'], $mine, true), 403, 'این کلاس به شما تخصیص داده نشده است.');
        } else {
            foreach (Student::whereIn('id', $clean['student_ids'])->get() as $s) {
                abort_unless($actor->teachesStudent($s), 403, 'یکی از دانش‌آموزان انتخابی در کلاس‌های شما نیست.');
            }
        }

        return $clean;
    }
}
