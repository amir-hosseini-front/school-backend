<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Students\Models\Student;
use App\Support\Jalali;
use App\Support\Notifications\Notifier;
use Carbon\Carbon;

/** اعلان غیبت، تأخیر و خروج زودهنگام به والدینی که «دریافت پیامک» برایشان فعال است */
final class AttendanceNotifier
{
    /**
     * @param array{status:string,early_leave:bool}|null $previous وضعیت قبلی همان روز (برای جلوگیری از اعلان تکراری)
     * @return int تعداد اعلان‌های جدید صف‌شده
     */
    public static function forStudent(Student $student, DailyAttendance $record, ?array $previous): int
    {
        $kinds = [];
        if ($record->status === 'unexcused' && ($previous['status'] ?? null) !== 'unexcused') {
            $kinds[] = 'absent';
        }
        if ($record->status === 'late' && ($previous['status'] ?? null) !== 'late') {
            $kinds[] = 'late';
        }
        if ($record->early_leave && ! ($previous['early_leave'] ?? false)) {
            $kinds[] = 'early';
        }
        if (! $kinds) {
            return 0;
        }

        $date = Jalali::format(Carbon::parse($record->attendance_date));
        $name = $student->full_name;
        $guardians = $student->guardians()->wherePivot('receive_sms', true)->whereNotNull('mobile')->get();

        $count = 0;
        foreach ($kinds as $kind) {
            $body = match ($kind) {
                'absent' => "اطلاعیه مدرسه: {$name} در تاریخ {$date} در مدرسه غایب بوده است.",
                'late' => "اطلاعیه مدرسه: {$name} در تاریخ {$date} ".($record->late_minutes ? "با {$record->late_minutes} دقیقه تأخیر" : 'با تأخیر').' وارد مدرسه شد.',
                default => "اطلاعیه مدرسه: {$name} در تاریخ {$date} زودتر از موعد مدرسه را ترک کرد.",
            };

            foreach ($guardians as $guardian) {
                $count += (int) Notifier::queue([
                    'channel' => 'sms',
                    'recipient_type' => 'guardian',
                    'recipient_id' => $guardian->id,
                    'recipient_name' => $guardian->full_name,
                    'recipient_mobile' => $guardian->mobile,
                    'subject' => 'حضور و غیاب',
                    'body' => $body,
                    'topic' => 'attendance',
                    'dedupe_key' => "att:{$student->id}:{$record->attendance_date->format('Y-m-d')}:{$kind}:{$guardian->id}",
                ]);
            }
        }

        return $count;
    }
}
