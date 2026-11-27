<?php

namespace App\Modules\Grades\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Auth;

/** مدیر/معاون (grades.approve) همه را می‌بیند؛ معلم فقط کلاس‌ها و درس‌های تخصیص‌یافته به خودش. */
final class GradesAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('grades.approve');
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
            throw \Illuminate\Validation\ValidationException::withMessages(['staff_id' => ['حساب شما به پرونده کارمندی متصل نیست. معلم آزمون را انتخاب کنید یا از مدیر بخواهید حساب را متصل کند.']]);
        }

        return $id;
    }

    /** null = همه کلاس‌ها */
    public static function classroomIds(): ?array
    {
        if (self::isManager()) {
            return null;
        }

        $staffId = self::staffId();

        return $staffId
            ? TeachingAssignment::where('staff_id', $staffId)->pluck('classroom_id')->map(fn ($v) => (int) $v)->unique()->values()->all()
            : [];
    }

    public static function teaches(int $classroomId, ?int $subjectId = null): bool
    {
        if (self::isManager()) {
            return true;
        }

        $staffId = self::staffId();
        if (! $staffId) {
            return false;
        }

        return TeachingAssignment::where('staff_id', $staffId)
            ->where('classroom_id', $classroomId)
            ->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))
            ->exists();
    }

    public static function canAccessStudent(Student $student): bool
    {
        $ids = self::classroomIds();

        return $ids === null || count(array_intersect($ids, $student->classroomIds())) > 0;
    }
}
