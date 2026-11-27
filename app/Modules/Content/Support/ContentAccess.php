<?php

namespace App\Modules\Content\Support;

use App\Models\User;
use App\Modules\Content\Models\ContentItem;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** دسترسی‌های ماژول محتوا: مدیر، معلم سازنده، دانش‌آموز و ولی */
final class ContentAccess
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    public static function isManager(): bool
    {
        $u = self::user();

        return (bool) $u && ($u->can('content.manage') || $u->can('library.manage'));
    }

    public static function staffId(): ?int
    {
        $user = self::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function student(): ?Student
    {
        $user = self::user();

        return $user ? Student::where('user_id', $user->id)->first() : null;
    }

    public static function guardian(): ?Guardian
    {
        $user = self::user();

        return $user ? Guardian::where('user_id', $user->id)->first() : null;
    }

    /** @return Collection<int, Student> */
    public static function students(): Collection
    {
        if (self::isManager()) {
            return Student::where('status', 'active')->orderBy('last_name')->get();
        }

        $guardian = self::guardian();
        if ($guardian) {
            return $guardian->students()->orderBy('first_name')->get();
        }

        $student = self::student();

        return $student ? collect([$student]) : collect();
    }

    public static function requireStudent(int|string|null $studentId = null): Student
    {
        $list = self::students();
        abort_if($list->isEmpty(), 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        if ($studentId) {
            $student = $list->firstWhere('id', (int) $studentId);
            abort_unless($student, 403, 'این دانش‌آموز در دسترس شما نیست.');

            return $student;
        }

        return $list->first();
    }

    public static function canManage(ContentItem $item): bool
    {
        if (self::isManager()) {
            return true;
        }

        return self::staffId() && (int) $item->staff_id === (int) self::staffId();
    }

    /** آیا این محتوا برای دانش‌آموز قابل مشاهده است؟ (انتشار + کلاس/پایه) */
    public static function visibleTo(ContentItem $item, Student $student): bool
    {
        if (self::canManage($item)) {
            return true;
        }
        if (! $item->is_published) {
            return false;
        }
        if ($item->classroom_id && ! in_array((int) $item->classroom_id, $student->classroomIds(), true)) {
            return false;
        }
        if ($item->grade_id && (int) $item->grade_id !== (int) $student->current_grade_id) {
            return false;
        }

        return true;
    }

    /** فیلتر کوئری محتواها برای یک دانش‌آموز */
    public static function scopeForStudent($query, Student $student)
    {
        $classrooms = $student->classroomIds() ?: [0];

        return $query->where('is_published', true)
            ->where(function ($w) use ($classrooms) {
                $w->whereNull('classroom_id')->orWhereIn('classroom_id', $classrooms);
            })
            ->where(function ($w) use ($student) {
                $w->whereNull('grade_id')->orWhere('grade_id', $student->current_grade_id);
            });
    }
}
