<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Models\Attachment;
use App\Modules\Classbook\Models\ClassActivity;
use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * پیوست تصویر، فایل، صوت و ویدئو برای جلسه یا فعالیت.
 * فایل‌ها روی دیسک خصوصی (storage/app/private) می‌مانند و فقط با دسترسی مجاز دانلود می‌شوند.
 */
class AttachmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['session', 'activity'])],
            'id' => ['required', 'integer'],
        ]);
        abort_unless($this->parentAllowed($data['type'], (int) $data['id']), 403);

        return response()->json([
            'data' => Attachment::where('attachable_type', $data['type'])->where('attachable_id', $data['id'])->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $request->validate([
            'attachable_type' => ['required', Rule::in(['session', 'activity'])],
            'attachable_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,mp3,m4a,wav,ogg,mp4,webm,mov'],
        ]);
        abort_unless($this->parentAllowed($data['attachable_type'], (int) $data['attachable_id']), 403);

        $file = $request->file('file');
        $path = Storage::disk('local')->putFile('classbook/'.SchoolContext::id(), $file);

        $attachment = new Attachment([
            'attachable_type' => $data['attachable_type'],
            'attachable_id' => $data['attachable_id'],
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
        ]);
        $attachment->uploaded_by = Auth::id();
        $attachment->save();

        return response()->json($attachment, 201);
    }

    public function download(int $id): StreamedResponse
    {
        $attachment = Attachment::findOrFail($id);
        abort_unless($this->parentAllowed($attachment->attachable_type, (int) $attachment->attachable_id), 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function destroy(int $id): JsonResponse
    {
        $attachment = Attachment::findOrFail($id);
        abort_unless($this->parentAllowed($attachment->attachable_type, (int) $attachment->attachable_id), 403);

        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();

        return response()->json(null, 204);
    }

    private function parentAllowed(string $type, int $id): bool
    {
        if ($type === 'session') {
            $session = ClassSession::find($id);

            return $session && ClassbookAccess::canAccessSession($session);
        }

        $activity = ClassActivity::find($id);

        return $activity && (ClassbookAccess::isManager() || (int) $activity->staff_id === (int) ClassbookAccess::staffId());
    }
}
