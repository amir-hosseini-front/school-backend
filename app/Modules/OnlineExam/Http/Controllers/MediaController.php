<?php

namespace App\Modules\OnlineExam\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamAttempt;
use App\Modules\OnlineExam\Models\ExamQuestion;
use App\Modules\OnlineExam\Support\ExamAccess;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** فایل تصویر/صوت/ویدئوی سؤال داخل آزمون (برای معلم و شرکت‌کننده) */
class MediaController extends Controller
{
    public function examQuestion(int $id): StreamedResponse
    {
        $q = ExamQuestion::findOrFail($id);
        $exam = Exam::findOrFail($q->exam_id);

        $allowed = ExamAccess::canManage($exam);
        if (! $allowed && ($student = ExamAccess::student())) {
            // دانش‌آموز فقط وقتی آزمون را شروع کرده باشد به فایل سؤال دسترسی دارد
            $allowed = ExamAttempt::where('exam_id', $exam->id)->where('student_id', $student->id)->exists();
        }
        abort_unless($allowed, 403);
        abort_unless($q->media_path && Storage::disk('local')->exists($q->media_path), 404, 'فایلی پیوست نشده است.');

        return Storage::disk('local')->response($q->media_path, $q->media_name, ['Content-Type' => $q->media_mime ?: 'application/octet-stream']);
    }
}
