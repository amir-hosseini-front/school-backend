<?php

namespace App\Modules\Comms\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;

/**
 * تبدیل «مخاطب» به فهرست گیرنده‌ها.
 *   audience = {type: school|grade|classroom|students|staff, grade_id?, classroom_id?, student_ids?[], who: [students, guardians, staff]}
 * ولی‌هایی که چند فرزند دارند یک‌بار (با فهرست نام فرزندان) دریافت می‌کنند.
 */
final class Audience
{
    /** @return array<int, array<string, mixed>> */
    public static function resolve(int $schoolId, array $spec): array
    {
        $type = $spec['type'] ?? 'classroom';
        $who = $spec['who'] ?? ['guardians'];
        $out = [];

        $classIds = match ($type) {
            'classroom' => [(int) ($spec['classroom_id'] ?? 0)],
            'grade' => Classroom::withoutGlobalScopes()->where('school_id', $schoolId)->where('grade_id', (int) ($spec['grade_id'] ?? 0))->pluck('id')->all(),
            default => [],
        };

        // ---- دانش‌آموزان
        $students = collect();
        if ($type === 'school') {
            $students = Student::withoutGlobalScopes()->where('school_id', $schoolId)->where('status', 'active')->get();
        } elseif ($type === 'classroom' || $type === 'grade') {
            foreach ($classIds as $cid) {
                $students = $students->concat(Student::withoutGlobalScopes()->where('school_id', $schoolId)->inClassroom($cid)->where('status', 'active')->get());
            }
            $students = $students->unique('id')->values();
        } elseif ($type === 'students') {
            $students = Student::withoutGlobalScopes()->where('school_id', $schoolId)->whereIn('id', array_map('intval', $spec['student_ids'] ?? []))->get();
        }

        if (in_array('students', $who, true)) {
            foreach ($students as $s) {
                $out[] = ['type' => 'student', 'id' => $s->id, 'user_id' => $s->user_id, 'name' => $s->full_name, 'mobile' => $s->mobile,
                    'email' => null, 'students' => [$s->full_name], 'student_ids' => [$s->id], 'receive_sms' => true];
            }
        }

        // ---- ولی‌ها
        if (in_array('guardians', $who, true) && $students->isNotEmpty()) {
            $byGuardian = [];
            foreach (Student::withoutGlobalScopes()->with('guardians')->whereIn('id', $students->pluck('id'))->get() as $s) {
                foreach ($s->guardians as $g) {
                    $row = $byGuardian[$g->id] ?? ['type' => 'guardian', 'id' => $g->id, 'user_id' => $g->user_id, 'name' => $g->full_name,
                        'mobile' => $g->mobile, 'email' => $g->email, 'students' => [], 'student_ids' => [], 'receive_sms' => false];
                    $row['students'][] = $s->full_name;
                    $row['student_ids'][] = $s->id;
                    $row['receive_sms'] = $row['receive_sms'] || (bool) $g->pivot->receive_sms;
                    $byGuardian[$g->id] = $row;
                }
            }
            array_push($out, ...array_values($byGuardian));
        }

        // ---- کارکنان
        if (in_array('staff', $who, true) || $type === 'staff') {
            $staffQuery = Staff::withoutGlobalScopes()->where('school_id', $schoolId)->where('status', 'active');
            if ($classIds) {
                $staffQuery->whereIn('id', TeachingAssignment::withoutGlobalScopes()->where('school_id', $schoolId)->whereIn('classroom_id', $classIds)->select('staff_id'));
            } elseif (! in_array($type, ['school', 'staff'], true)) {
                $staffQuery->whereRaw('1 = 0'); // گروه مشخص دانش‌آموزان: کارمند به‌طور خودکار اضافه نمی‌شود
            }
            foreach ($staffQuery->get() as $t) {
                $out[] = ['type' => 'staff', 'id' => $t->id, 'user_id' => $t->user_id, 'name' => $t->full_name, 'mobile' => $t->mobile,
                    'email' => $t->email ?? null, 'students' => [], 'student_ids' => [], 'receive_sms' => true];
            }
        }

        return $out;
    }
}
