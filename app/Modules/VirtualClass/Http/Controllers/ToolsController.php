<?php

namespace App\Modules\VirtualClass\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\VirtualClass\Models\File;
use App\Modules\VirtualClass\Models\Message;
use App\Modules\VirtualClass\Models\Poll;
use App\Modules\VirtualClass\Models\Session;
use App\Modules\VirtualClass\Models\Stroke;
use App\Modules\VirtualClass\Support\VcAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ابزارهای داخل کلاس: چت و پرسش‌وپاسخ، نظرسنجی/آزمون کوتاه، تخته سفید و فایل‌ها */
class ToolsController extends Controller
{
    // ------------------------------------------------------------ چت و پرسش
    public function messages(Request $request, int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        $after = (int) $request->query('after', 0);

        $rows = Message::where('session_id', $s->id)->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        $names = User::whereIn('id', $rows->pluck('user_id')->merge($rows->pluck('answered_by'))->filter()->unique())->pluck('name', 'id');
        $hostUser = (int) DB::table('staff')->where('id', $s->staff_id)->value('user_id');

        return response()->json([
            'chat_enabled' => $s->chat_enabled,
            'data' => $rows->map(fn (Message $m) => [
                'id' => $m->id, 'kind' => $m->kind, 'body' => $m->body, 'user_id' => $m->user_id, 'name' => $names[$m->user_id] ?? '—',
                'is_host' => (int) $m->user_id === $hostUser, 'answer' => $m->answer, 'answered_by' => $m->answered_by ? ($names[$m->answered_by] ?? null) : null,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function postMessage(Request $request, int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        abort_unless(in_array($s->status, ['scheduled', 'live'], true), 422, 'جلسه پایان یافته است.');
        $d = $request->validate(['kind' => ['required', 'in:chat,question'], 'body' => ['required', 'string', 'max:1000']]);
        abort_if($d['kind'] === 'chat' && ! $s->chat_enabled && $role !== 'host', 403, 'چت این جلسه توسط معلم بسته شده است. می‌توانید پرسش ثبت کنید.');

        $m = new Message();
        $m->session_id = $s->id;
        $m->user_id = Auth::id();
        $m->kind = $d['kind'];
        $m->body = trim($d['body']);
        $m->created_at = now();
        $m->save();

        return response()->json(['id' => $m->id], 201);
    }

    public function answer(Request $request, int $messageId): JsonResponse
    {
        $m = Message::findOrFail($messageId);
        VcAccess::host($m->session_id);
        abort_unless($m->kind === 'question', 422, 'فقط به پرسش‌ها می‌توان پاسخ داد.');
        $d = $request->validate(['answer' => ['required', 'string', 'max:2000']]);
        $m->forceFill(['answer' => trim($d['answer']), 'answered_by' => Auth::id(), 'answered_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------ نظرسنجی سریع / آزمون کوتاه
    public function polls(int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        $polls = Poll::where('session_id', $s->id)->orderByDesc('id')->limit(30)->get();
        $votes = DB::table('vc_votes')->whereIn('poll_id', $polls->pluck('id'))->get()->groupBy('poll_id');

        return response()->json(['data' => $polls->map(function (Poll $p) use ($votes, $role) {
            $list = $votes->get($p->id, collect());
            $mine = $list->firstWhere('user_id', Auth::id());
            $showResults = $role === 'host' || $mine || $p->status === 'closed';

            return [
                'id' => $p->id, 'question' => $p->question, 'options' => $p->options, 'status' => $p->status, 'is_quiz' => $p->correct_index !== null,
                'my_vote' => $mine?->option_index, 'total' => $list->count(),
                'counts' => $showResults ? collect(range(0, count($p->options) - 1))->map(fn ($i) => $list->where('option_index', $i)->count())->all() : null,
                'correct_index' => ($role === 'host' || $p->status === 'closed') ? $p->correct_index : null,
            ];
        })->values()]);
    }

    public function createPoll(Request $request, int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        $d = $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:150'],
            'correct_index' => ['nullable', 'integer', 'min:0', 'max:5'],
        ]);
        $options = array_values(array_map('trim', $d['options']));
        if (isset($d['correct_index']) && $d['correct_index'] >= count($options)) {
            abort(422, 'گزینه صحیح نامعتبر است.');
        }

        $p = new Poll();
        $p->session_id = $s->id;
        $p->question = trim($d['question']);
        $p->options = $options;
        $p->correct_index = $d['correct_index'] ?? null;
        $p->status = 'open';
        $p->created_by = Auth::id();
        $p->save();

        return response()->json(['id' => $p->id], 201);
    }

    public function vote(Request $request, int $pollId): JsonResponse
    {
        $p = Poll::findOrFail($pollId);
        [$s, $role] = VcAccess::session($p->session_id);
        abort_unless($p->status === 'open', 422, 'این نظرسنجی بسته شده است.');
        $d = $request->validate(['option' => ['required', 'integer', 'min:0', 'max:5']]);
        abort_unless($d['option'] < count($p->options), 422, 'گزینه نامعتبر است.');

        $inserted = DB::table('vc_votes')->insertOrIgnore(['poll_id' => $p->id, 'user_id' => Auth::id(), 'option_index' => $d['option'], 'created_at' => now()]);
        abort_unless($inserted, 422, 'شما قبلاً رأی داده‌اید.');

        return response()->json(['ok' => true], 201);
    }

    public function closePoll(int $pollId): JsonResponse
    {
        $p = Poll::findOrFail($pollId);
        VcAccess::host($p->session_id);
        $p->forceFill(['status' => 'closed'])->save();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------ تخته سفید
    public function board(Request $request, int $id): JsonResponse
    {
        [$s] = VcAccess::session($id);
        $clientVersion = (int) $request->query('version', -1);
        $after = $clientVersion === (int) $s->board_version ? (int) $request->query('after', 0) : 0;

        $rows = Stroke::where('session_id', $s->id)->where('id', '>', $after)->orderBy('id')->limit(500)->get();

        return response()->json([
            'version' => (int) $s->board_version, 'can_draw' => VcAccess::isHost($s) || $s->student_draw,
            'strokes' => $rows->map(fn (Stroke $r) => ['id' => $r->id, 'user_id' => $r->user_id, 'data' => $r->data])->values(),
        ]);
    }

    public function stroke(Request $request, int $id): JsonResponse
    {
        [$s, $role] = VcAccess::session($id);
        abort_unless($role === 'host' || $s->student_draw, 403, 'نوشتن روی تخته برای دانش‌آموزان فعال نیست.');
        abort_unless(in_array($s->status, ['scheduled', 'live'], true), 422, 'جلسه پایان یافته است.');

        $d = $request->validate([
            'data' => ['required', 'array'],
            'data.c' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'data.w' => ['required', 'numeric', 'min:1', 'max:60'],
            'data.p' => ['required', 'array', 'min:1', 'max:2000'],
            'data.p.*' => ['array', 'size:2'],
            'data.p.*.*' => ['numeric', 'between:-1,2'],
        ]);

        $r = new Stroke();
        $r->session_id = $s->id;
        $r->user_id = Auth::id();
        $r->data = $d['data'];
        $r->created_at = now();
        $r->save();

        return response()->json(['id' => $r->id], 201);
    }

    public function clearBoard(int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        DB::transaction(function () use ($s) {
            Stroke::where('session_id', $s->id)->delete();
            $s->forceFill(['board_version' => $s->board_version + 1])->save();
        });

        return response()->json(['version' => (int) $s->board_version]);
    }

    // ------------------------------------------------------------ فایل‌ها
    public function files(int $id): JsonResponse
    {
        [$s] = VcAccess::session($id);

        return response()->json(['data' => File::where('session_id', $s->id)->orderByDesc('id')->get(['id', 'name', 'mime', 'size', 'created_at'])]);
    }

    public function uploadFile(Request $request, int $id): JsonResponse
    {
        $s = VcAccess::host($id);
        $request->validate(['file' => ['required', 'file', 'max:51200', 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,jpg,jpeg,png,webp,gif,mp3,mp4,zip,txt']]);
        $up = $request->file('file');

        $f = new File();
        $f->session_id = $s->id;
        $f->name = mb_substr($up->getClientOriginalName(), 0, 200);
        $f->path = Storage::disk('local')->putFile('vc/'.$s->school_id.'/files', $up);
        $f->mime = $up->getClientMimeType();
        $f->size = $up->getSize();
        $f->uploaded_by = Auth::id();
        $f->save();

        return response()->json($f->only(['id', 'name', 'mime', 'size']), 201);
    }

    public function downloadFile(int $fileId): StreamedResponse
    {
        $f = File::findOrFail($fileId);
        VcAccess::session($f->session_id);
        abort_unless(Storage::disk('local')->exists($f->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($f->path, $f->name);
    }

    public function deleteFile(int $fileId): JsonResponse
    {
        $f = File::findOrFail($fileId);
        VcAccess::host($f->session_id);
        Storage::disk('local')->delete($f->path);
        $f->delete();

        return response()->json(null, 204);
    }
}
