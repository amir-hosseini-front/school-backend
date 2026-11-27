<?php

namespace App\Modules\VirtualClass\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Modules\VirtualClass\Models\Participant;
use App\Modules\VirtualClass\Models\Session;
use App\Modules\VirtualClass\Support\VcAccess;
use App\Modules\VirtualClass\Support\VcNotifier;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تعریف جلسه زنده، ورود به جلسه، حضور و غیاب و گزارش مشارکت */
class SessionController extends Controller
{
    /** فهرست‌های لازم برای فرم */
    public function meta(): JsonResponse
    {
        $year = AcademicYear::where('is_current', true)->first(['id']);
        $manager = VcAccess::isManager();
        $mine = $manager ? null : \App\Modules\Staff\Models\TeachingAssignment::where('staff_id', VcAccess::staffId() ?? 0)->get(['classroom_id', 'subject_id']);

        return response()->json([
            'is_manager' => $manager,
            'classrooms' => Classroom::query()->when($year, fn ($q) => $q->where('academic_year_id', $year->id))->where('is_active', true)
                ->when($mine, fn ($q) => $q->whereIn('id', $mine->pluck('classroom_id')->unique()->all() ?: [0]))->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::orderBy('name')->get(['id', 'name']),
            'assignments' => $mine ?? [],
            'staff' => $manager ? Staff::where('status', 'active')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'photo_path'])->map(fn ($s) => ['id' => $s->id, 'full_name' => $s->full_name]) : [],
            'own_staff_id' => VcAccess::staffId(),
            'jitsi_domain' => config('vc.jitsi_domain'),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $q = Session::query()->orderByDesc('starts_at');
        $scope = $request->query('scope', 'all');

        if (VcAccess::isManager()) {
            // همه جلسات مدرسه
        } elseif ($staffId = VcAccess::staffId()) {
            $q->where('staff_id', $staffId);
        } else {
            $student = VcAccess::student();
            abort_unless($student, 403, 'حساب شما به پرونده دانش‌آموز یا کارمند متصل نیست.');
            $q->whereIn('classroom_id', $student->classroomIds() ?: [0]);
        }

        if ($scope === 'upcoming') {
            $q->whereIn('status', ['scheduled', 'live'])->where('ends_at', '>=', now()->subHours(2))->reorder()->orderBy('starts_at');
        } elseif ($scope === 'past') {
            $q->where(fn ($w) => $w->whereIn('status', ['ended', 'cancelled'])->orWhere('ends_at', '<', now()->subHours(2)));
        }
        if ($request->filled('classroom_id')) {
            $q->where('classroom_id', $request->query('classroom_id'));
        }

        $page = $q->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $classes = Classroom::pluck('name', 'id');
        $subjects = Subject::pluck('name', 'id');
        $staff = DB::table('staff')->where('school_id', SchoolContext::id())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($s) => [$s->id => trim($s->first_name.' '.$s->last_name)]);

        $page->getCollection()->transform(fn (Session $s) => $this->row($s, $classes, $subjects, $staff));

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        $classes = Classroom::pluck('name', 'id');
        $subjects = Subject::pluck('name', 'id');
        $staff = DB::table('staff')->where('school_id', SchoolContext::id())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($x) => [$x->id => trim($x->first_name.' '.$x->last_name)]);

        return response()->json($this->row($s, $classes, $subjects, $staff) + ['role' => $role, 'description' => $s->description, 'jitsi_domain' => config('vc.jitsi_domain')]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $this->validated($request);
        abort_unless(VcAccess::teaches((int) $d['classroom_id']), 403, 'این کلاس به شما تخصیص داده نشده است.');

        $s = new Session();
        $s->fill($d);
        $s->staff_id = VcAccess::isManager() ? ($request->input('staff_id') ?: VcAccess::staffId()) : VcAccess::staffId();
        abort_unless($s->staff_id, 422, 'معلم جلسه مشخص نیست؛ حساب شما به پرونده کارمندی متصل نیست.');
        $s->room_key = Str::lower(Str::random(24));
        $s->status = 'scheduled';
        $s->created_by = Auth::id();
        $s->save();

        $queued = $request->boolean('notify') ? VcNotifier::announce($s) : 0;

        return response()->json(['session' => $s, 'notified' => $queued], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        abort_if(in_array($s->status, ['ended', 'cancelled'], true), 422, 'جلسه پایان‌یافته یا لغوشده قابل ویرایش نیست.');
        $d = $this->validated($request);
        $s->fill(collect($d)->except('classroom_id')->all())->save();

        return response()->json($s);
    }

    public function destroy(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        abort_if(DB::table('vc_participants')->where('session_id', $s->id)->exists(), 422, 'برای جلسه‌ای که برگزار شده نمی‌توان حذف کرد؛ آن را لغو کنید.');
        $s->delete();

        return response()->json(null, 204);
    }

    public function start(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        abort_unless(in_array($s->status, ['scheduled', 'live'], true), 422, 'این جلسه قابل شروع نیست.');
        if ($s->status === 'scheduled') {
            $s->forceFill(['status' => 'live', 'started_at' => now()])->save();
        }

        return response()->json($s);
    }

    public function end(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        abort_unless($s->status === 'live', 422, 'جلسه در حال برگزاری نیست.');
        $s->forceFill(['status' => 'ended', 'ended_at' => now()])->save();

        return response()->json($s);
    }

    public function cancel(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        abort_unless($s->status === 'scheduled', 422, 'فقط جلسه برگزارنشده را می‌توان لغو کرد.');
        $s->forceFill(['status' => 'cancelled'])->save();
        VcNotifier::announce($s, 'لغو شد — کلاس آنلاین');

        return response()->json($s);
    }

    /** ارسال (دوباره) لینک جلسه برای دانش‌آموزان */
    public function notify(int $id): JsonResponse
    {
        $s = VcAccess::host($id);

        return response()->json(['notified' => VcNotifier::announce($s, 'یادآوری کلاس آنلاین')]);
    }

    /** ورود به جلسه: ثبت حضور و برگرداندن نشانی ورود */
    public function join(int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        abort_if(in_array($s->status, ['ended', 'cancelled'], true), 422, 'این جلسه به پایان رسیده یا لغو شده است.');

        if ($role === 'student') {
            $open = $s->status === 'live' || now()->gte($s->starts_at->copy()->subMinutes(10));
            abort_unless($open, 422, 'ورود از ۱۰ دقیقه قبل از شروع ممکن است.');
            abort_unless($s->status === 'live' || now()->lte($s->ends_at), 422, 'زمان این جلسه گذشته است.');
        } elseif ($s->status === 'scheduled') {
            $s->forceFill(['status' => 'live', 'started_at' => now()])->save(); // ورود معلم، جلسه را زنده می‌کند
        }

        $student = $role === 'student' ? VcAccess::student() : null;
        $p = Participant::where('session_id', $s->id)->where('user_id', Auth::id())->first() ?? new Participant();
        $p->session_id = $s->id;
        $p->user_id = Auth::id();
        $p->student_id = $student?->id;
        $p->role = $role === 'host' ? 'teacher' : 'student';
        $p->first_joined_at ??= now();
        $p->last_seen_at = now();
        $p->joins = (int) $p->joins + 1;
        $p->save();

        $name = Auth::user()->name;
        $urls = $s->provider === 'jitsi' ? VcNotifier::jitsiUrl($s, $name) : ['url' => $s->external_url, 'url_low' => $s->external_url];

        return response()->json(['provider' => $s->provider, 'url' => $urls['url'], 'url_low' => $urls['url_low'], 'status' => $s->status]);
    }

    /** ضربان حضور: هر ~۳۰ ثانیه از صفحه جلسه؛ مدت مشارکت را جمع می‌زند */
    public function ping(int $id): JsonResponse
    {
        [$s] = VcAccess::session($id);
        $p = Participant::where('session_id', $s->id)->where('user_id', Auth::id())->first();
        if (! $p) {
            return response()->json(['ok' => false], 409);
        }
        $delta = $p->last_seen_at ? min(90, max(0, (int) $p->last_seen_at->diffInSeconds(now()))) : 0;
        $p->forceFill(['total_seconds' => $p->total_seconds + $delta, 'last_seen_at' => now()])->save();

        return response()->json(['ok' => true, 'status' => $s->fresh()->status]);
    }

    /** فهرست حاضرین آنلاین + گزارش مشارکت و حضور و غیاب همه دانش‌آموزان کلاس */
    public function participants(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        $roster = Student::inClassroom($s->classroom_id)->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'student_code', 'photo_path']);
        $byStudent = Participant::where('session_id', $s->id)->whereNotNull('student_id')->get()->keyBy('student_id');
        $min = $s->min_minutes * 60;

        $rows = $roster->map(function (Student $st) use ($byStudent, $min) {
            $p = $byStudent->get($st->id);
            $seconds = (int) ($p?->total_seconds ?? 0);

            return [
                'student_id' => $st->id, 'name' => $st->full_name, 'code' => $st->student_code,
                'online' => $p && $p->last_seen_at && $p->last_seen_at->gt(now()->subSeconds(90)),
                'joined' => (bool) $p, 'joins' => (int) ($p?->joins ?? 0), 'first_joined_at' => $p?->first_joined_at, 'minutes' => (int) round($seconds / 60),
                'status' => $p ? ($seconds >= $min ? 'present' : 'partial') : 'absent',
            ];
        })->values();

        return response()->json([
            'min_minutes' => $s->min_minutes,
            'online' => $rows->where('online', true)->count(),
            'summary' => $rows->countBy('status')->all(),
            'rows' => $rows,
        ]);
    }

    // ---------- ابزارها ----------
    private function row(Session $s, $classes, $subjects, $staff): array
    {
        return [
            'id' => $s->id, 'title' => $s->title, 'classroom_id' => $s->classroom_id, 'classroom' => $classes[$s->classroom_id] ?? null,
            'subject' => $s->subject_id ? ($subjects[$s->subject_id] ?? null) : null, 'teacher' => $staff[$s->staff_id] ?? null, 'staff_id' => $s->staff_id,
            'starts_at' => $s->starts_at->toIso8601String(), 'ends_at' => $s->ends_at->toIso8601String(), 'status' => $s->status, 'provider' => $s->provider,
            'allow_recording' => $s->allow_recording, 'chat_enabled' => $s->chat_enabled, 'student_draw' => $s->student_draw, 'min_minutes' => $s->min_minutes,
            'external_url' => VcAccess::isHost($s) ? $s->external_url : null,
        ];
    }

    private function validated(Request $request): array
    {
        $school = SchoolContext::id();
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'provider' => ['required', Rule::in(['jitsi', 'external'])],
            'external_url' => ['nullable', 'url', 'max:500'],
            'allow_recording' => ['boolean'],
            'chat_enabled' => ['boolean'],
            'student_draw' => ['boolean'],
            'min_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
        ]);

        if ($d['provider'] === 'external' && empty($d['external_url'])) {
            throw ValidationException::withMessages(['external_url' => ['برای سرویس بیرونی (زوم، گوگل میت، …) لینک جلسه را وارد کنید.']]);
        }
        $d['min_minutes'] = $d['min_minutes'] ?? 10;

        return $d;
    }
}
