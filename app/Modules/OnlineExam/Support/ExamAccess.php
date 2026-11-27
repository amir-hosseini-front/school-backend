<?php

namespace App\Modules\OnlineExam\Support;

use App\Modules\OnlineExam\Models\Exam;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class ExamAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('exams.manage');
    }

    public static function staffId(): ?int
    {
        $user = Auth::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function requireStaffId(): int
    {
        $id = self::staffId();
        if (! $id) {
            throw ValidationException::withMessages(['staff_id' => ['حساب شما به پرونده کارمندی متصل نیست. از مدیر بخواهید در پرونده شما «حساب کاربری» بسازد.']]);
        }

        return $id;
    }

    public static function student(): ?Student
    {
        $user = Auth::user();

        return $user ? Student::where('user_id', $user->id)->first() : null;
    }

    public static function requireStudent(): Student
    {
        $student = self::student();
        abort_unless($student, 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        return $student;
    }

    /** آیا کاربر جاری این کلاس (و درس) را تدریس می‌کند؟ مدیر همیشه مجاز است. */
    public static function teaches(int $classroomId, ?int $subjectId = null): bool
    {
        if (self::isManager()) {
            return true;
        }
        $staffId = self::staffId();

        return $staffId && TeachingAssignment::where('staff_id', $staffId)
            ->where('classroom_id', $classroomId)
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->exists();
    }

    /** آیا کاربر جاری این درس را در جایی تدریس می‌کند؟ (برای ثبت سؤال در بانک) */
    public static function teachesSubject(int $subjectId): bool
    {
        if (self::isManager()) {
            return true;
        }
        $staffId = self::staffId();

        return $staffId && TeachingAssignment::where('staff_id', $staffId)->where('subject_id', $subjectId)->exists();
    }

    public static function canManage(Exam $exam): bool
    {
        return self::isManager() || (int) $exam->staff_id === (int) self::staffId();
    }

    public static function targetsStudent(Exam $exam, int $studentId): bool
    {
        return $exam->targetedStudents()->where('students.id', $studentId)->exists();
    }
}
