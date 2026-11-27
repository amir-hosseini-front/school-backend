<?php

namespace App\Modules\VirtualClass\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\VirtualClass\Models\Participant;
use App\Modules\VirtualClass\Models\Recording;
use App\Modules\VirtualClass\Models\Session;
use App\Modules\VirtualClass\Support\VcAccess;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** آرشیو ضبط جلسه‌ها + کنترل دسترسی (کل کلاس، فقط غایب‌ها، فقط معلم) */
class RecordingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Recording::query()->orderByDesc('id');
        $student = null;
        $isHost = VcAccess::isManager();

        if (! $isHost && ($staffId = VcAccess::staffId())) {
            $isHost = true;
            $q->whereIn('session_id', Session::where('staff_id', $staffId)->select('id'));
        } elseif (! $isHost) {
            $student = VcAccess::student();
            abort_unless($student, 403);
            $q->whereIn('session_id', Session::whereIn('classroom_id', $student->classroomIds() ?: [0])->select('id'))->where('access', '!=', 'teacher');
        }
        if ($request->filled('session_id')) {
            $q->where('session_id', $request->query('session_id'));
        }
        if ($request->filled('q')) {
            $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], trim((string) $request->query('q'))).'%');
        }

        $rows = $q->limit(200)->get();
        $sessions = Session::whereIn('id', $rows->pluck('session_id'))->get()->keyBy('id');
        $present = $student ? Participant::where('student_id', $student->id)->whereIn('session_id', $rows->pluck('session_id'))->get()->keyBy('session_id') : collect();
        $classes = \App\Modules\Structure\Models\Classroom::pluck('name', 'id');

        $out = $rows->filter(function (Recording $r) use ($student, $sessions, $present) {
            if (! $student) {
                return true;
            }

            return $r->access === 'class' || $this->wasAbsent($sessions->get($r->session_id), $present->get($r->session_id));
        })->map(fn (Recording $r) => [
            'id' => $r->id, 'title' => $r->title, 'kind' => $r->kind, 'access' => $r->access, 'size' => (int) $r->size, 'duration' => $r->duration_seconds,
            'session_id' => $r->session_id, 'session_title' => $sessions->get($r->session_id)?->title, 'classroom' => $classes[$sessions->get($r->session_id)?->classroom_id] ?? null,
            'date' => $sessions->get($r->session_id)?->starts_at?->toDateString(), 'created_at' => $r->created_at,
        ])->values();

        return response()->json(['is_host' => $isHost, 'data' => $out]);
    }

    public function store(Request $request, int $sessionId): JsonResponse
    {
        $s = VcAccess::host($sessionId);
        $d = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'access' => ['required', Rule::in(['class', 'absent', 'teacher'])],
            'url' => ['nullable', 'url', 'max:500'],
            'duration_seconds' => ['nullable', 'integer', 'min:1'],
            'file' => ['nullable', 'file', 'max:'.config('vc.max_recording_kb'), 'mimes:mp4,webm,mov,mp3,m4a,ogg'],
        ]);
        if (! $request->hasFile('file') && empty($d['url'])) {
            throw ValidationException::withMessages(['file' => ['فایل ضبط یا لینک آن را وارد کنید.']]);
        }

        $r = new Recording();
        $r->session_id = $s->id;
        $r->title = $d['title'];
        $r->access = $d['access'];
        $r->duration_seconds = $d['duration_seconds'] ?? null;
        $r->created_by = Auth::id();
        if ($request->hasFile('file')) {
            $up = $request->file('file');
            $r->kind = 'file';
            $r->path = Storage::disk('local')->putFile('vc/'.SchoolContext::id().'/recordings', $up);
            $r->mime = $up->getClientMimeType();
            $r->size = $up->getSize();
        } else {
            $r->kind = 'link';
            $r->url = $d['url'];
        }
        $r->save();

        return response()->json(['id' => $r->id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $r = Recording::findOrFail($id);
        VcAccess::host($r->session_id);
        $d = $request->validate(['title' => ['required', 'string', 'max:200'], 'access' => ['required', Rule::in(['class', 'absent', 'teacher'])]]);
        $r->fill($d)->save();

        return response()->json($r);
    }

    public function destroy(int $id): JsonResponse
    {
        $r = Recording::findOrFail($id);
        VcAccess::host($r->session_id);
        if ($r->path) {
            Storage::disk('local')->delete($r->path);
        }
        $r->delete();

        return response()->json(null, 204);
    }

    /** مجوز تماشا: برای فایل، نشانی امضاشده موقت (۲ ساعت) برای پخش در پخش‌کننده؛ برای لینک، خود لینک */
    public function play(int $id): JsonResponse
    {
        $r = Recording::findOrFail($id);
        $s = Session::findOrFail($r->session_id);

        if (! VcAccess::isHost($s)) {
            $student = VcAccess::student();
            abort_unless($student && in_array((int) $s->classroom_id, array_map('intval', $student->classroomIds()), true), 403, 'دسترسی به این ضبط مجاز نیست.');
            abort_if($r->access === 'teacher', 403, 'این ضبط فقط برای معلم است.');
            if ($r->access === 'absent') {
                abort_unless($this->wasAbsent($s, Participant::where('session_id', $s->id)->where('student_id', $student->id)->first()), 403, 'این ضبط فقط برای دانش‌آموزان غایب در جلسه فعال است.');
            }
        }

        if ($r->kind === 'link') {
            return response()->json(['kind' => 'link', 'url' => $r->url]);
        }

        return response()->json(['kind' => 'file', 'mime' => $r->mime, 'url' => URL::temporarySignedRoute('vc.stream', now()->addHours(2), ['id' => $r->id])]);
    }

    /** پخش فایل (با پشتیبانی از Range برای جلو/عقب‌کردن)؛ فقط با نشانی امضاشده */
    public function stream(int $id): BinaryFileResponse
    {
        $r = Recording::withoutGlobalScopes()->where('kind', 'file')->findOrFail($id);
        abort_unless($r->path && Storage::disk('local')->exists($r->path), 404);

        return response()->file(Storage::disk('local')->path($r->path), ['Content-Type' => $r->mime ?: 'video/mp4']);
    }

    /** دانش‌آموز «غایب» = حضورش در جلسه کمتر از حداقل مدت تعیین‌شده بوده است */
    private function wasAbsent(?Session $s, ?Participant $p): bool
    {
        if (! $s) {
            return false;
        }

        return ! $p || (int) $p->total_seconds < $s->min_minutes * 60;
    }
}
