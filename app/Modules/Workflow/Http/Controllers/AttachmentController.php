<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Workflow\Models\Attachment;
use App\Modules\Workflow\Models\Correspondence;
use App\Modules\Workflow\Models\Document;
use App\Modules\Workflow\Models\Meeting;
use App\Modules\Workflow\Models\Submission;
use App\Modules\Workflow\Models\Task;
use App\Modules\Workflow\Support\History;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** پیوست فایل برای درخواست، جلسه، نامه، سند، مجوز و وظیفه (روی دیسک خصوصی) */
class AttachmentController extends Controller
{
    private const TYPES = ['submission', 'meeting', 'correspondence', 'document', 'permit', 'task'];

    private function can(string $type, int $id, User $u, bool $write): bool
    {
        $staff = $u->canAny(['workflow.view', 'workflow.manage']);
        $manage = $u->can('workflow.manage');

        return match ($type) {
            'submission' => ($s = Submission::with('steps')->find($id)) && ($s->requested_by === $u->id || $staff || $s->steps->contains(fn ($st) => $st->approver_user_id === $u->id || ($st->approver_role && $u->hasRole($st->approver_role)))),
            'task' => ($t = Task::find($id)) && ($t->assignee_id === $u->id || $t->created_by === $u->id || $staff),
            'meeting' => ($m = Meeting::with('attendees')->find($id)) && ($staff || $m->created_by === $u->id || $m->attendees->contains('user_id', $u->id)) && (! $write || $m->status !== 'finalized'),
            'correspondence' => ($c = Correspondence::find($id)) && ($manage || ($staff && ! $c->is_confidential && ! $write)),
            'document' => ($d = Document::find($id)) && ($manage || ($staff && ! $d->is_confidential && ! $write)),
            'permit' => $manage || ($staff && ! $write),
            default => false,
        };
    }

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'in:'.implode(',', self::TYPES)], 'id' => ['required', 'integer']]);
        abort_unless($this->can($d['type'], $d['id'], $request->user(), false), 403);

        return response()->json(['data' => Attachment::with('uploader:id,name')->where('attachable_type', $d['type'])->where('attachable_id', $d['id'])->orderByDesc('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'in:'.implode(',', self::TYPES)], 'id' => ['required', 'integer'], 'file' => ['required', 'file', 'max:20480']]);
        abort_unless($this->can($d['type'], $d['id'], $request->user(), true), 403);
        $f = $request->file('file');
        $path = Storage::disk('local')->putFileAs('workflow/'.(SchoolContext::id() ?? 0).'/'.$d['type'], $f, bin2hex(random_bytes(10)).'.'.strtolower($f->getClientOriginalExtension()));
        $a = Attachment::create(['attachable_type' => $d['type'], 'attachable_id' => $d['id'], 'name' => mb_substr($f->getClientOriginalName(), 0, 200), 'path' => $path, 'size' => $f->getSize(), 'mime' => $f->getClientMimeType(), 'uploaded_by' => $request->user()->id]);
        History::log('attachment_added', $d['type'], $d['id'], $a->name);

        return response()->json($a, 201);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $a = Attachment::findOrFail($id);
        abort_unless($this->can($a->attachable_type, $a->attachable_id, $request->user(), false), 403);
        abort_unless(Storage::disk('local')->exists($a->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($a->path, $a->name);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $a = Attachment::findOrFail($id);
        $u = $request->user();
        abort_unless($a->uploaded_by === $u->id || $u->can('workflow.manage'), 403);
        abort_unless($this->can($a->attachable_type, $a->attachable_id, $u, true), 403);
        Storage::disk('local')->delete($a->path);
        $a->delete();
        History::log('attachment_removed', $a->attachable_type, $a->attachable_id, $a->name);

        return response()->json(null, 204);
    }
}
