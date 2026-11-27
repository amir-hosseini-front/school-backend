<?php

namespace App\Modules\Comms\Support;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Auth;

/** هویت ارتباطی کاربر جاری: کارمند، ولی یا دانش‌آموز (+ مدیر ارتباطات) و قواعد «چه کسی به چه کسی» */
final class Actor
{
    public function __construct(
        public User $user,
        public string $kind, // staff | guardian | student | none
        public ?Staff $staff,
        public ?Guardian $guardian,
        public ?Student $student,
        public bool $manager,
    ) {
    }

    public static function current(): self
    {
        $user = Auth::user();
        abort_unless($user, 401);
        $staff = Staff::where('user_id', $user->id)->first();
        $guardian = $staff ? null : Guardian::where('user_id', $user->id)->first();
        $student = ($staff || $guardian) ? null : Student::where('user_id', $user->id)->first();

        return new self($user, $staff ? 'staff' : ($guardian ? 'guardian' : ($student ? 'student' : 'none')), $staff, $guardian, $student, (bool) $user->can('comms.manage'));
    }

    /** دانش‌آموزهای مرتبط با این فرد: ولی = فرزندان، دانش‌آموز = خودش */
    public function myStudents()
    {
        if ($this->guardian) {
            return $this->guardian->students()->get();
        }
        if ($this->student) {
            return collect([$this->student]);
        }

        return collect();
    }

    public function teachesStudent(Student $s): bool
    {
        return $this->staff && TeachingAssignment::where('staff_id', $this->staff->id)->whereIn('classroom_id', $s->classroomIds() ?: [0])->exists();
    }

    public function teacherClassroomIds(): array
    {
        return $this->staff ? TeachingAssignment::where('staff_id', $this->staff->id)->pluck('classroom_id')->unique()->all() : [];
    }

    /** آیا معلم/کارمند staffId معلم یکی از فرزندان (دانش‌آموزان) این فرد است؟ */
    public function staffTeachesMyStudents(int $staffId): bool
    {
        foreach ($this->myStudents() as $s) {
            if (TeachingAssignment::where('staff_id', $staffId)->whereIn('classroom_id', $s->classroomIds() ?: [0])->exists()) {
                return true;
            }
        }

        return false;
    }
}
