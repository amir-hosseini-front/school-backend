<?php

namespace App\Modules\Services\Support;

use App\Models\User;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** دسترسی ولی/دانش‌آموز به پروندهٔ خدمات جانبی */
final class ServicesAccess
{
    public static function user(): ?User
    {
        return Auth::user();
    }

    public static function isManager(): bool
    {
        return (bool) self::user()?->can('services.manage');
    }

    /** @return Collection<int, Student> فرزندان ولی، یا خود دانش‌آموز */
    public static function ownStudents(): Collection
    {
        $user = self::user();
        if (! $user) {
            return collect();
        }
        $guardian = Guardian::where('user_id', $user->id)->first();
        if ($guardian) {
            return $guardian->students()->orderBy('first_name')->get();
        }
        $student = Student::where('user_id', $user->id)->first();

        return $student ? collect([$student]) : collect();
    }

    public static function requireOwn(int|string|null $studentId): Student
    {
        $list = self::ownStudents();
        abort_if($list->isEmpty(), 403, 'حساب شما به پروندهٔ دانش‌آموزی متصل نیست.');
        $student = $studentId ? $list->firstWhere('id', (int) $studentId) : $list->first();
        abort_unless($student, 403, 'این دانش‌آموز در دسترس شما نیست.');

        return $student;
    }
}
