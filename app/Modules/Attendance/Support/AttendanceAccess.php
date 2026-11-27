<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Auth;

/** مدیر همه کلاس‌ها را می‌بیند؛ معلم فقط کلاس‌هایی را که به او تخصیص داده شده. */
final class AttendanceAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('attendance.manage');
    }

    public static function staffId(): ?int
    {
        $user = Auth::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    /** null = همه کلاس‌ها (مدیر) */
    public static function classroomIds(): ?array
    {
        if (self::isManager()) {
            return null;
        }

        $staffId = self::staffId();
        if (! $staffId) {
            return [];
        }

        return TeachingAssignment::where('staff_id', $staffId)->pluck('classroom_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    public static function canAccessClassroom(int $classroomId): bool
    {
        $ids = self::classroomIds();

        return $ids === null || in_array($classroomId, $ids, true);
    }

    public static function canAccessStudent(Student $student): bool
    {
        $ids = self::classroomIds();

        return $ids === null || count(array_intersect($ids, $student->classroomIds())) > 0;
    }
}
