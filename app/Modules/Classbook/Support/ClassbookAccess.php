<?php

namespace App\Modules\Classbook\Support;

use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** قواعد دسترسی دفتر کلاسی: مدیر همه را می‌بیند؛ معلم فقط جلسات و کلاس‌های خودش را. */
final class ClassbookAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('classbook.manage');
    }

    /** پرونده کارمندیِ متصل به کاربر جاری */
    public static function staffId(): ?int
    {
        $user = Auth::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function canAccessSession(ClassSession $session): bool
    {
        return self::isManager() || (int) $session->staff_id === (int) self::staffId();
    }

    /** آیا معلم جاری این کلاس (و در صورت داده‌شدن، این درس) را تدریس می‌کند؟ */
    public static function teachesClassroom(int $classroomId, ?int $subjectId = null): bool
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

    /** برای کاربری که مدیر نیست، پرونده کارمندی الزامی است */
    public static function requireStaffId(): int
    {
        $id = self::staffId();
        if (! $id) {
            throw ValidationException::withMessages(['staff_id' => ['حساب شما به پرونده کارمندی متصل نیست. از مدیر بخواهید در پرونده شما «حساب کاربری» بسازد.']]);
        }

        return $id;
    }
}
