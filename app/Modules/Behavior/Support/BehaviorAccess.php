<?php

namespace App\Modules\Behavior\Support;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** دسترسی‌های ماژول انضباط و مشاوره */
final class BehaviorAccess
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    public static function staffId(): ?int
    {
        $user = self::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function isManager(): bool
    {
        $u = self::user();

        return (bool) $u && $u->can('behavior.manage');
    }

    /** مشاهدهٔ پرونده‌ها و یادداشت‌های محرمانه */
    public static function canSeeConfidential(): bool
    {
        $u = self::user();

        return (bool) $u && ($u->can('counseling.view') || $u->can('counseling.manage'));
    }

    public static function canCounsel(): bool
    {
        $u = self::user();

        return (bool) $u && $u->can('counseling.manage');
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
        if (self::isManager() || self::canSeeConfidential()) {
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

    public static function canAccess(Student $student): bool
    {
        if (self::isManager() || self::canSeeConfidential() || self::user()?->can('behavior.view')) {
            return true;
        }

        return self::students()->contains(fn (Student $s) => (int) $s->id === (int) $student->id);
    }
}
