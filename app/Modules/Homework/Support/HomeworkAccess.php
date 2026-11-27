<?php

namespace App\Modules\Homework\Support;

use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HomeworkAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('homework.manage');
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

    /** دانش‌آموز متصل به کاربر جاری (پنل دانش‌آموز) */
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

    public static function canManage(Homework $hw): bool
    {
        return self::isManager() || (int) $hw->staff_id === (int) self::staffId();
    }

    public static function targetsStudent(Homework $hw, int $studentId): bool
    {
        if ($hw->target === 'class') {
            return Student::inClassroom($hw->classroom_id)->where('id', $studentId)->exists();
        }

        return DB::table('homework_students')->where('homework_id', $hw->id)->where('student_id', $studentId)->exists();
    }

    /** مهلت مؤثر برای این دانش‌آموز (با احتساب تمدید) */
    public static function deadline(Homework $hw, ?HomeworkSubmission $sub): Carbon
    {
        $due = $hw->due_at->copy();

        return ($sub?->extension_until && $sub->extension_until->gt($due)) ? $sub->extension_until->copy() : $due;
    }

    /** آیا دانش‌آموز هم‌اکنون می‌تواند پاسخ بفرستد؟ @return array{open:bool, reason:?string} */
    public static function submitState(Homework $hw, ?HomeworkSubmission $sub): array
    {
        if ($sub?->status === 'needs_revision') {
            return ['open' => true, 'reason' => null];
        }
        if ($sub?->status === 'reviewed') {
            return ['open' => false, 'reason' => 'این تکلیف بررسی شده و بسته است.'];
        }
        if (now()->gt(self::deadline($hw, $sub))) {
            return ['open' => false, 'reason' => 'مهلت ارسال تمام شده است.'];
        }
        if ($sub && $sub->status === 'submitted' && ! $hw->allow_resubmit) {
            return ['open' => false, 'reason' => 'ارسال مجدد برای این تکلیف مجاز نیست.'];
        }

        return ['open' => true, 'reason' => null];
    }

    /** وضعیت نمایشی: not_done | overdue | submitted | reviewed | needs_revision */
    public static function state(Homework $hw, ?HomeworkSubmission $sub): string
    {
        if ($sub && in_array($sub->status, ['submitted', 'reviewed', 'needs_revision'], true)) {
            return $sub->status;
        }

        return now()->gt(self::deadline($hw, $sub)) ? 'overdue' : 'not_done';
    }
}
