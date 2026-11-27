<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Models\ContentFile;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Content\Support\ContentAccess;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** پیوست فایل/لینک محتوا و دانلود امن */
class ItemFileController extends Controller
{
    private const RULE = ['required', 'file', 'max:51200', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,mp3,m4a,wav,ogg,mp4,webm,mov,zip'];

    public function upload(Request $request, int $itemId): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $item = ContentItem::findOrFail($itemId);
        abort_unless(ContentAccess::canManage($item), 403);

        $request->validate(['file' => self::RULE]);
        $upload = $request->file('file');

        $file = new ContentFile([
            'item_id' => $item->id,
            'path' => Storage::disk('local')->putFile('content/'.SchoolContext::id(), $upload),
            'original_name' => mb_substr($upload->getClientOriginalName(), 0, 200),
            'mime' => $upload->getClientMimeType(),
            'size' => $upload->getSize(),
            'sort_order' => (int) $item->files()->count(),
        ]);
        $file->uploaded_by = Auth::id();
        $file->save();

        return response()->json($file, 201);
    }

    public function addLink(Request $request, int $itemId): JsonResponse
    {
        $item = ContentItem::findOrFail($itemId);
        abort_unless(ContentAccess::canManage($item), 403);

        $data = $request->validate([
            'url' => ['required', 'url', 'max:500'],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        $file = ContentFile::create([
            'school_id' => $item->school_id,
            'item_id' => $item->id,
            'url' => $data['url'],
            'original_name' => $data['title'] ?? null,
            'sort_order' => (int) $item->files()->count(),
            'uploaded_by' => Auth::id(),
        ]);

        return response()->json($file, 201);
    }

    public function download(int $id): StreamedResponse
    {
        $file = ContentFile::findOrFail($id);
        $item = $file->item ?? null;
        abort_unless($item, 404);

        $allowed = ContentAccess::canManage($item);
        if (! $allowed) {
            $student = ContentAccess::student();
            $guardian = ContentAccess::guardian();
            $students = $guardian ? $guardian->students()->get() : collect();

            $allowed = ($student && ContentAccess::visibleTo($item, $student))
                || $students->contains(fn ($s) => ContentAccess::visibleTo($item, $s));
        }

        abort_unless($allowed, 403, 'دسترسی به این فایل مجاز نیست.');
        abort_unless($file->path && Storage::disk('local')->exists($file->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($file->path, $file->original_name ?: basename($file->path));
    }

    public function destroy(int $id): JsonResponse
    {
        $file = ContentFile::findOrFail($id);
        $item = $file->item;
        abort_unless($item && ContentAccess::canManage($item), 403);

        if ($file->path) {
            Storage::disk('local')->delete($file->path);
        }
        $file->delete();

        return response()->json(null, 204);
    }
}
