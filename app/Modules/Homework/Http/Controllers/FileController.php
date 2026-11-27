<?php

namespace App\Modules\Homework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkFile;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\Homework\Support\HomeworkAccess;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * پیوست تکلیف (PDF، تصویر، متن، صوت، ویدئو) و فایل پاسخ دانش‌آموز (از جمله عکس دست‌نویس با دوربین).
 * فایل‌ها روی دیسک خصوصی می‌مانند و فقط با دسترسی مجاز دانلود می‌شوند.
 */
class FileController extends Controller
{
    private const RULE = ['required', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,gif,heic,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,mp3,m4a,wav,ogg,mp4,webm,mov'];

    /** معلم: پیوست روی خود تکلیف */
    public function storeForHomework(Request $request, int $homeworkId): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $hw = Homework::findOrFail($homeworkId);
        abort_unless(HomeworkAccess::canManage($hw), 403);

        $request->validate(['file' => self::RULE]);

        return response()->json($this->save($request, 'homework', $hw->id), 201);
    }

    /** دانش‌آموز: فایل پاسخ (تا پیش از پایان مهلت یا در حالت «نیازمند اصلاح») */
    public function storeForSubmission(Request $request, int $homeworkId): JsonResponse
    {
        $student = HomeworkAccess::requireStudent();
        $hw = Homework::findOrFail($homeworkId);
        abort_unless(HomeworkAccess::targetsStudent($hw, $student->id), 403, 'این تکلیف برای شما تعریف نشده است.');

        $sub = HomeworkSubmission::firstOrNew(['homework_id' => $hw->id, 'student_id' => $student->id]);
        $state = HomeworkAccess::submitState($hw, $sub->exists ? $sub : null);
        abort_unless($state['open'], 422, $state['reason'] ?? 'ارسال فایل ممکن نیست.');
        abort_if($hw->kind === 'quiz', 422, 'این تکلیف چندگزینه‌ای است و فایل نمی‌پذیرد.');

        $request->validate(['file' => self::RULE]);

        if (! $sub->exists) {
            $sub->save(); // ردیف پاسخ با وضعیت «انجام‌نشده» تا لحظه ارسال نهایی
        }

        return response()->json($this->save($request, 'submission', $sub->id), 201);
    }

    public function download(int $id): StreamedResponse
    {
        $file = HomeworkFile::findOrFail($id);
        abort_unless($this->canRead($file), 403);
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($file->path, $file->original_name);
    }

    public function destroy(int $id): JsonResponse
    {
        $file = HomeworkFile::findOrFail($id);
        abort_unless($this->canDelete($file), 403, 'حذف این فایل مجاز نیست.');

        Storage::disk('local')->delete($file->path);
        $file->delete();

        return response()->json(null, 204);
    }

    // ---------- ابزارها ----------

    private function save(Request $request, string $type, int $ownerId): HomeworkFile
    {
        $upload = $request->file('file');

        $file = new HomeworkFile([
            'owner_type' => $type,
            'owner_id' => $ownerId,
            'path' => Storage::disk('local')->putFile('homework/'.SchoolContext::id(), $upload),
            'original_name' => mb_substr($upload->getClientOriginalName(), 0, 200),
            'mime' => $upload->getClientMimeType(),
            'size' => $upload->getSize(),
        ]);
        $file->uploaded_by = Auth::id();
        $file->save();

        return $file;
    }

    private function canRead(HomeworkFile $file): bool
    {
        if ($file->owner_type === 'homework') {
            $hw = Homework::find($file->owner_id);
            if (! $hw) {
                return false;
            }
            if (HomeworkAccess::canManage($hw)) {
                return true;
            }
            $student = HomeworkAccess::student();

            return $student && HomeworkAccess::targetsStudent($hw, $student->id);
        }

        $sub = HomeworkSubmission::with('homework')->find($file->owner_id);
        if (! $sub) {
            return false;
        }

        return HomeworkAccess::canManage($sub->homework) || (int) HomeworkAccess::student()?->id === (int) $sub->student_id;
    }

    private function canDelete(HomeworkFile $file): bool
    {
        if ($file->owner_type === 'homework') {
            $hw = Homework::find($file->owner_id);

            return $hw && HomeworkAccess::canManage($hw);
        }

        // فایل پاسخ را فقط خود دانش‌آموز و فقط تا وقتی ارسال باز است می‌تواند حذف کند
        $sub = HomeworkSubmission::with('homework')->find($file->owner_id);
        $student = HomeworkAccess::student();
        if (! $sub || ! $student || (int) $student->id !== (int) $sub->student_id) {
            return false;
        }

        return HomeworkAccess::submitState($sub->homework, $sub)['open'];
    }
}
