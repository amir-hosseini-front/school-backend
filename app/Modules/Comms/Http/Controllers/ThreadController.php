<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Comms\Models\Message;
use App\Modules\Comms\Models\Thread;
use App\Modules\Comms\Support\Actor;
use App\Modules\Comms\Support\Dispatcher;
use App\Modules\Comms\Support\Settings;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** گفتگوی خصوصی بین معلم، ولی و دانش‌آموز؛ با محدودیت نقش و کلاس */
class ThreadController extends Controller
{
    /** مخاطبان قابل پیام‌دادن (جستجو بر اساس نام؛ حداکثر ۳۰ نتیجه) */
    public function contacts(Request $request): JsonResponse
    {
        $actor = Actor::current();
        $q = trim((string) $request->query('q', ''));
        $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $out = [];

        if ($actor->kind === 'staff' || $actor->manager) {
            abort_if(mb_strlen($q) < 2, 422, 'حداقل دو حرف از نام را وارد کنید.');

            // دانش‌آموزان و ولی‌های قابل دسترس
            $studentQuery = Student::query()->where('status', 'active')->where(fn ($w) => $w->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term));
            if (! $actor->manager) {
                $ids = collect($actor->teacherClassroomIds())->flatMap(fn ($cid) => Student::inClassroom($cid)->pluck('students.id'))->unique()->values()->all();
                $studentQuery->whereIn('id', $ids ?: [0]);
            }
            foreach ($studentQuery->with('guardians')->limit(15)->get() as $s) {
                $out[] = ['type' => 'student', 'id' => $s->id, 'name' => $s->full_name, 'student_id' => $s->id, 'label' => 'دانش‌آموز', 'has_account' => (bool) $s->user_id];
                foreach ($s->guardians as $g) {
                    $out[] = ['type' => 'guardian', 'id' => $g->id, 'name' => $g->full_name, 'student_id' => $s->id, 'label' => 'ولی '.$s->full_name, 'has_account' => (bool) $g->user_id];
                }
            }
            foreach (Staff::where('status', 'active')->where(fn ($w) => $w->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term))->limit(10)->get() as $t) {
                if ($t->user_id !== Auth::id()) {
                    $out[] = ['type' => 'staff', 'id' => $t->id, 'name' => $t->full_name, 'student_id' => null, 'label' => 'کارمند', 'has_account' => (bool) $t->user_id];
                }
            }
        } else {
            // ولی / دانش‌آموز: معلم‌های کلاس‌های فرزندان
            $setting = Settings::for((int) SchoolContext::id());
            $allowed = $actor->kind === 'guardian' ? $setting->allow_parent_message : $setting->allow_student_message;
            abort_unless($allowed, 403, 'ارسال پیام مستقیم به معلم در این مدرسه فعال نیست. می‌توانید تیکت ثبت کنید.');

            foreach ($actor->myStudents() as $s) {
                $staffIds = \App\Modules\Staff\Models\TeachingAssignment::whereIn('classroom_id', $s->classroomIds() ?: [0])->pluck('staff_id')->unique();
                foreach (Staff::whereIn('id', $staffIds)->get() as $t) {
                    $out[] = ['type' => 'staff', 'id' => $t->id, 'name' => $t->full_name, 'student_id' => $s->id, 'label' => 'معلم '.$s->full_name, 'has_account' => (bool) $t->user_id];
                }
            }
        }

        return response()->json(['data' => array_slice($out, 0, 30)]);
    }

    public function index(Request $request): JsonResponse
    {
        $uid = Auth::id();
        $q = Thread::query()->whereIn('id', DB::table('comm_thread_users')->where('user_id', $uid)->select('thread_id'));

        if ($request->filled('q')) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%';
            $q->where(fn ($w) => $w->where('subject', 'like', $term)->orWhereIn('id', Message::where('body', 'like', $term)->select('thread_id')));
        }

        $page = $q->orderByDesc('last_message_at')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $ids = $page->getCollection()->pluck('id');

        $reads = DB::table('comm_thread_users')->where('user_id', $uid)->whereIn('thread_id', $ids)->pluck('last_read_at', 'thread_id');
        $last = Message::whereIn('thread_id', $ids)->orderBy('id')->get()->groupBy('thread_id')->map->last();
        $peers = DB::table('comm_thread_users as tu')->join('users as u', 'u.id', '=', 'tu.user_id')->whereIn('tu.thread_id', $ids)->where('tu.user_id', '!=', $uid)
            ->get(['tu.thread_id', 'u.name'])->groupBy('thread_id')->map(fn ($g) => $g->pluck('name')->implode('، '));

        $page->getCollection()->transform(function (Thread $t) use ($reads, $last, $peers, $uid) {
            $m = $last->get($t->id);
            $readAt = $reads[$t->id] ?? null;

            return [
                'id' => $t->id, 'subject' => $t->subject, 'peers' => $peers[$t->id] ?? '', 'last_message_at' => $t->last_message_at,
                'preview' => $m ? mb_substr($m->body, 0, 90) : '',
                'unread' => $m && (int) $m->user_id !== (int) $uid && (! $readAt || $m->created_at->gt(\Carbon\Carbon::parse($readAt))),
            ];
        });

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $t = $this->mine($id);
        DB::table('comm_thread_users')->where('thread_id', $t->id)->where('user_id', Auth::id())->update(['last_read_at' => now()]);

        $names = User::whereIn('id', DB::table('comm_thread_users')->where('thread_id', $t->id)->pluck('user_id'))->pluck('name', 'id');

        return response()->json([
            'thread' => $t,
            'participants' => $names,
            'messages' => Message::where('thread_id', $t->id)->orderBy('id')->get()->map(fn (Message $m) => [
                'id' => $m->id, 'body' => $m->body, 'created_at' => $m->created_at, 'user_id' => $m->user_id, 'user_name' => $names[$m->user_id] ?? '—', 'mine' => (int) $m->user_id === (int) Auth::id(),
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $actor = Actor::current();
        $d = $request->validate([
            'recipient_type' => ['required', Rule::in(['guardian', 'staff', 'student'])],
            'recipient_id' => ['required', 'integer'],
            'student_id' => ['nullable', 'integer'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        [$recipient, $userId, $mobile] = $this->resolveRecipient($d['recipient_type'], (int) $d['recipient_id']);
        $this->assertAllowed($actor, $d['recipient_type'], $recipient, $d['student_id'] ?? null);

        $thread = DB::transaction(function () use ($d, $userId) {
            $t = new Thread();
            $t->fill(['subject' => $d['subject']]);
            $t->student_id = $d['student_id'] ?? null;
            $t->created_by = Auth::id();
            $t->last_message_at = now();
            $t->save();

            foreach (array_filter([Auth::id(), $userId]) as $uid) {
                DB::table('comm_thread_users')->insert(['thread_id' => $t->id, 'user_id' => $uid, 'last_read_at' => $uid === Auth::id() ? now() : null]);
            }
            $m = new Message();
            $m->thread_id = $t->id;
            $m->user_id = Auth::id();
            $m->body = $d['body'];
            $m->save();

            return $t;
        });

        $warning = null;
        if (! $userId) {
            // گیرنده حساب ندارد: متن به‌صورت پیامک در صف قرار می‌گیرد
            Dispatcher::sms((int) SchoolContext::id(), $d['recipient_type'], (int) $recipient->id, $recipient->full_name, $mobile, $d['subject'],
                Actor::current()->user->name.': '.mb_substr($d['body'], 0, 300), "thr:{$thread->id}:first");
            $warning = 'گیرنده حساب کاربری ندارد؛ پیام به‌صورت پیامک در صف قرار گرفت و امکان پاسخ در سامانه ندارد.';
        }

        return response()->json(['thread' => $thread, 'warning' => $warning], 201);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $t = $this->mine($id);
        $d = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $m = new Message();
        $m->thread_id = $t->id;
        $m->user_id = Auth::id();
        $m->body = $d['body'];
        $m->save();
        $t->forceFill(['last_message_at' => now()])->save();
        DB::table('comm_thread_users')->where('thread_id', $t->id)->where('user_id', Auth::id())->update(['last_read_at' => now()]);

        return response()->json($m, 201);
    }

    // ---------------------------------------------------------------- ابزارها

    private function mine(int $id): Thread
    {
        $t = Thread::findOrFail($id);
        abort_unless(DB::table('comm_thread_users')->where('thread_id', $t->id)->where('user_id', Auth::id())->exists(), 403);

        return $t;
    }

    /** @return array{0:object, 1:?int, 2:?string} */
    private function resolveRecipient(string $type, int $id): array
    {
        $model = match ($type) {
            'guardian' => Guardian::findOrFail($id),
            'staff' => Staff::findOrFail($id),
            default => Student::findOrFail($id),
        };

        return [$model, $model->user_id, $model->mobile ?? null];
    }

    /** قواعد «چه کسی به چه کسی»: معلم فقط کلاس خودش، ولی/دانش‌آموز فقط معلم‌های خودش و طبق تنظیمات مدرسه */
    private function assertAllowed(Actor $actor, string $type, object $recipient, ?int $studentId): void
    {
        if ($actor->manager) {
            return;
        }

        if ($actor->kind === 'staff') {
            if ($type === 'staff') {
                return;
            }
            $student = $type === 'student' ? $recipient : ($studentId ? Student::find($studentId) : null);
            abort_unless($student, 422, 'برای پیام به ولی، دانش‌آموز مربوط را مشخص کنید.');
            abort_unless($actor->teachesStudent($student), 403, 'این دانش‌آموز در کلاس‌های شما نیست.');
            if ($type === 'guardian') {
                abort_unless($recipient->students()->where('students.id', $student->id)->exists(), 403, 'این فرد ولی دانش‌آموز انتخابی نیست.');
            }

            return;
        }

        $setting = Settings::for((int) SchoolContext::id());
        $enabled = $actor->kind === 'guardian' ? $setting->allow_parent_message : ($actor->kind === 'student' ? $setting->allow_student_message : false);
        abort_unless($enabled, 403, 'ارسال پیام مستقیم در این مدرسه برای شما فعال نیست. می‌توانید تیکت ثبت کنید.');
        abort_unless($type === 'staff' && $actor->staffTeachesMyStudents((int) $recipient->id), 403, 'فقط می‌توانید به معلم‌های کلاس‌های خودتان پیام بدهید.');
    }
}
