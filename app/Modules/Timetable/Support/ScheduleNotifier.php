<?php

namespace App\Modules\Timetable\Support;

use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Timetable\Models\Change;
use App\Modules\Timetable\Models\Event;
use App\Modules\Timetable\Models\Period;
use App\Support\Jalali;
use App\Support\Notifications\Notifier;
use Carbon\Carbon;

/** اعلان تغییر برنامه برای دانش‌آموزان، والدین (با «دریافت پیامک») و معلم‌های درگیر. فقط در صف اعلان‌ها ثبت می‌شود. */
final class ScheduleNotifier
{
    public static function forChange(Change $change): int
    {
        $classroom = Classroom::find($change->classroom_id);
        $period = Period::find($change->period_id);
        $date = Carbon::parse($change->date);
        $when = TimetableAccess::DAY_NAMES[TimetableAccess::weekday($date)].' '.Jalali::format($date);
        $where = ($classroom?->name ?? 'کلاس').' — '.($period?->name ?? 'زنگ');

        $parts = match ($change->type) {
            'cancel' => ["کلاس لغو شد: {$where}، {$when}."],
            'extra' => ["کلاس اضافه: {$where}، {$when}، ساعت ".($change->start_time ?? $period?->start_time).'.'],
            default => ["تغییر برنامه: {$where}، {$when}."],
        };
        if ($change->type !== 'cancel') {
            $bits = [];
            if ($change->staff_id) {
                $bits[] = 'معلم: '.(Staff::find($change->staff_id)?->full_name ?? '');
            }
            if ($change->room) {
                $bits[] = 'مکان: '.$change->room;
            }
            if ($change->start_time || $change->end_time) {
                $bits[] = 'ساعت: '.($change->start_time ?? $period?->start_time).' تا '.($change->end_time ?? $period?->end_time);
            }
            if ($change->online_link) {
                $bits[] = 'لینک ورود: '.$change->online_link;
            }
            $parts[] = implode('، ', array_filter($bits));
        }
        if ($change->reason) {
            $parts[] = 'دلیل: '.$change->reason;
        }
        $body = trim(implode(' ', array_filter($parts)));

        $students = Student::inClassroom($change->classroom_id)->where('status', 'active')->get();
        $staffIds = array_filter([$change->staff_id, optional(\App\Modules\Timetable\Models\Slot::find($change->slot_id))->staff_id]);

        return self::send('ttc:'.$change->id.':'.$change->updated_at?->timestamp, 'تغییر برنامه کلاس', $body, $change->school_id, $students, array_unique($staffIds));
    }

    public static function forEvent(Event $event): int
    {
        $date = Carbon::parse($event->date);
        $when = TimetableAccess::DAY_NAMES[TimetableAccess::weekday($date)].' '.Jalali::format($date);
        $time = $event->start_time ? ' ساعت '.$event->start_time : '';
        $label = ['exam' => 'امتحان', 'parent_meeting' => 'جلسه اولیا', 'extracurricular' => 'کلاس فوق‌برنامه', 'online_class' => 'کلاس آنلاین'][$event->type] ?? 'رویداد';
        $body = "{$label}: {$event->title}، {$when}{$time}".($event->room ? '، مکان: '.$event->room : '').($event->online_link ? '، لینک: '.$event->online_link : '').'.';

        if ($event->classroom_id) {
            $students = Student::inClassroom($event->classroom_id)->where('status', 'active')->get();
        } elseif ($event->grade_id) {
            $students = collect();
            foreach (Classroom::where('grade_id', $event->grade_id)->pluck('id') as $cid) {
                $students = $students->concat(Student::inClassroom($cid)->where('status', 'active')->get());
            }
            $students = $students->unique('id')->values();
        } else {
            $students = Student::where('status', 'active')->get();
        }

        return self::send('tte:'.$event->id.':'.$event->updated_at?->timestamp, $label, $body, $event->school_id, $students, array_filter([$event->staff_id]));
    }

    private static function send(string $key, string $subject, string $body, int $schoolId, $students, array $staffIds): int
    {
        $queued = 0;
        $base = ['school_id' => $schoolId, 'channel' => 'sms', 'subject' => $subject, 'body' => $body, 'topic' => 'timetable'];

        foreach ($students as $student) {
            if ($student->mobile) {
                $queued += (int) Notifier::queue($base + [
                    'recipient_type' => 'student', 'recipient_id' => $student->id, 'recipient_name' => $student->full_name,
                    'recipient_mobile' => $student->mobile, 'dedupe_key' => "{$key}:s{$student->id}",
                ]);
            }
            foreach ($student->guardians()->wherePivot('receive_sms', true)->whereNotNull('mobile')->get() as $g) {
                $queued += (int) Notifier::queue($base + [
                    'recipient_type' => 'guardian', 'recipient_id' => $g->id, 'recipient_name' => $g->full_name,
                    'recipient_mobile' => $g->mobile, 'dedupe_key' => "{$key}:s{$student->id}:g{$g->id}",
                ]);
            }
        }

        foreach (Staff::whereIn('id', $staffIds)->whereNotNull('mobile')->get() as $staff) {
            $queued += (int) Notifier::queue($base + [
                'recipient_type' => 'staff', 'recipient_id' => $staff->id, 'recipient_name' => $staff->full_name,
                'recipient_mobile' => $staff->mobile, 'dedupe_key' => "{$key}:t{$staff->id}",
            ]);
        }

        return $queued;
    }
}
