<?php

namespace App\Modules\VirtualClass\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\VirtualClass\Models\Session;
use Illuminate\Support\Facades\Auth;

/** نقش کاربر در یک کلاس مجازی: میزبان (معلم/مدیر) یا دانش‌آموز ثبت‌نام‌شده؛ بقیه دسترسی ندارند */
final class VcAccess
{
    public static function isManager(): bool
    {
        return (bool) Auth::user()?->can('vc.manage');
    }

    public static function staffId(): ?int
    {
        $u = Auth::user();

        return $u ? Staff::where('user_id', $u->id)->value('id') : null;
    }

    public static function student(): ?Student
    {
        $u = Auth::user();

        return $u ? Student::where('user_id', $u->id)->first() : null;
    }

    /** معلم این کلاس را تدریس می‌کند؟ */
    public static function teaches(int $classroomId): bool
    {
        if (self::isManager()) {
            return true;
        }
        $sid = self::staffId();

        return $sid && TeachingAssignment::where('staff_id', $sid)->where('classroom_id', $classroomId)->exists();
    }

    public static function isHost(Session $s): bool
    {
        return self::isManager() || (int) $s->staff_id === (int) self::staffId();
    }

    /** @return array{0:Session, 1:string} [جلسه، نقش host|student] */
    public static function session(int $id): array
    {
        $s = Session::findOrFail($id);
        if (self::isHost($s)) {
            return [$s, 'host'];
        }
        $student = self::student();
        abort_unless($student && in_array((int) $s->classroom_id, array_map('intval', $student->classroomIds()), true), 403, 'شما در این کلاس ثبت‌نام نیستید.');

        return [$s, 'student'];
    }

    public static function host(int $id): Session
    {
        [$s, $role] = self::session($id);
        abort_unless($role === 'host', 403, 'فقط معلم کلاس این کار را می‌تواند انجام دهد.');

        return $s;
    }
}
