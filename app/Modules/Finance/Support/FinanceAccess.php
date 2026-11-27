<?php

namespace App\Modules\Finance\Support;

use App\Models\User;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** دسترسی به دانش‌آموزان در بخش مالی: ولی → فرزندان، دانش‌آموز → خودش، مدیر → همه */
final class FinanceAccess
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    public static function isManager(): bool
    {
        $u = self::user();

        return (bool) $u && ($u->can('finance.manage') || $u->can('finance.view'));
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

        $user = self::user();
        $student = $user ? Student::where('user_id', $user->id)->first() : null;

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
        return self::isManager() || self::students()->contains(fn (Student $s) => (int) $s->id === (int) $student->id);
    }
}
