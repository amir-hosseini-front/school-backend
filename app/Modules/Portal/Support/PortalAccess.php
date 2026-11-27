<?php

namespace App\Modules\Portal\Support;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * هویت کاربر در پنل دانش‌آموز/والدین و تعیین دانش‌آموزان قابل دسترس.
 *   - دانش‌آموز: فقط خودش
 *   - ولی: فرزندانش (از جدول guardian_student)
 *   - مدیر/معاون با مجوز portal.manage: همه دانش‌آموزان مدرسه
 */
final class PortalAccess
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    public static function guardian(): ?Guardian
    {
        $user = self::user();

        return $user ? Guardian::where('user_id', $user->id)->first() : null;
    }

    /** دانش‌آموز متصل به حساب کاربری (برای پنل دانش‌آموز) */
    public static function student(): ?Student
    {
        $user = self::user();

        return $user ? Student::where('user_id', $user->id)->first() : null;
    }

    public static function staffId(): ?int
    {
        $user = self::user();

        return $user ? Staff::where('user_id', $user->id)->value('id') : null;
    }

    public static function isManager(): bool
    {
        return (bool) self::user()?->can('portal.manage');
    }

    public static function isGuardian(): bool
    {
        return self::guardian() !== null;
    }

    /** فرزندان ولی جاری */
    public static function children(): Collection
    {
        $guardian = self::guardian();

        return $guardian ? $guardian->students()->orderBy('first_name')->get() : collect();
    }

    /** @return Collection<int, Student> */
    public static function accessible(): Collection
    {
        if (self::isManager()) {
            return Student::where('status', 'active')->orderBy('last_name')->get();
        }

        $guardian = self::guardian();
        if ($guardian) {
            return self::children();
        }

        $student = self::student();

        return $student ? collect([$student]) : collect();
    }

    public static function canAccess(Student $student): bool
    {
        if (self::isManager()) {
            return true;
        }

        return self::accessible()->contains(fn (Student $s) => (int) $s->id === (int) $student->id);
    }

    /** دانش‌آموز درخواستی (یا اولین دانش‌آموز قابل دسترس) با بررسی دسترسی */
    public static function requireStudent(int|string|null $studentId = null): Student
    {
        $list = self::accessible();
        abort_if($list->isEmpty(), 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        if ($studentId) {
            $student = $list->firstWhere('id', (int) $studentId);
            abort_unless($student, 403, 'این دانش‌آموز در دسترس شما نیست.');

            return $student;
        }

        return $list->first();
    }

    public static function requireGuardian(): Guardian
    {
        $guardian = self::guardian();
        abort_unless($guardian, 403, 'این بخش مخصوص ولی دانش‌آموز است.');

        return $guardian;
    }

    /** ردیف اتصال ولی به دانش‌آموز (برای سطح دسترسی هر فرزند) */
    public static function pivot(Student $student): ?object
    {
        $guardian = self::guardian();

        return $guardian ? $guardian->students()->whereKey($student->id)->first()?->pivot : null;
    }
}
