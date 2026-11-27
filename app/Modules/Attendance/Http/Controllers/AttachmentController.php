<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AbsenceRequest;
use App\Modules\Attendance\Models\AttendanceAttachment;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Attendance\Support\AttendanceAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** مدرک غیبت (نامه پزشک و ...) برای رکورد حضور و غیاب یا درخواست موجه‌سازی؛ روی دیسک خصوصی */
class AttachmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['record', 'request'])], 'id' => ['required', 'integer']]);
        abort_unless($this->allowed($data['type'], (int) $data['id']), 403);

        return response()->json([
            'data' => AttendanceAttachment::where('attachable_type', $data['type'])->where('attachable_id', $data['id'])->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $request->validate([
            'attachable_type' => ['required', Rule::in(['record', 'request'])],
            'attachable_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx'],
        ]);
        abort_unless($this->allowed($data['attachable_type'], (int) $data['attachable_id']), 403);

        $file = $request->file('file');
        $item = new AttendanceAttachment([
            'attachable_type' => $data['attachable_type'],
            'attachable_id' => $data['attachable_id'],
            'path' => Storage::disk('local')->putFile('attendance/'.SchoolContext::id(), $file),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
        ]);
        $item->uploaded_by = Auth::id();
        $item->save();

        return response()->json($item, 201);
    }

    public function download(int $id): StreamedResponse
    {
        $item = AttendanceAttachment::findOrFail($id);
        abort_unless($this->allowed($item->attachable_type, (int) $item->attachable_id), 403);
        abort_unless(Storage::disk('local')->exists($item->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($item->path, $item->original_name);
    }

    public function destroy(int $id): JsonResponse
    {
        $item = AttendanceAttachment::findOrFail($id);
        abort_unless($this->allowed($item->attachable_type, (int) $item->attachable_id), 403);

        Storage::disk('local')->delete($item->path);
        $item->delete();

        return response()->json(null, 204);
    }

    private function allowed(string $type, int $id): bool
    {
        if ($type === 'request') {
            $req = AbsenceRequest::with('student')->find($id);

            return $req && AttendanceAccess::canAccessStudent($req->student);
        }

        $record = DailyAttendance::find($id);
        if (! $record) {
            return false;
        }
        if ($record->subject_type === 'staff') {
            return AttendanceAccess::isManager();
        }

        $student = Student::find($record->student_id);

        return $student && AttendanceAccess::canAccessStudent($student);
    }
}
