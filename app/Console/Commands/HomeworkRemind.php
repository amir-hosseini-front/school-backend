<?php

namespace App\Console\Commands;

use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Support\Jalali;
use App\Support\Notifications\Notifier;
use Illuminate\Console\Command;

/** یادآوری سررسید تکلیف به دانش‌آموز و والدین (ساعتی اجرا می‌شود) */
class HomeworkRemind extends Command
{
    protected $signature = 'homework:remind';

    protected $description = 'ارسال یادآوری پیش از سررسید تکالیف تحویل‌نشده (صف اعلان‌ها)';

    public function handle(): int
    {
        $now = now();

        $homeworks = Homework::withoutGlobalScopes()
            ->with(['subject:id,name'])
            ->where('remind_hours', '>', 0)
            ->where('due_at', '>', $now)
            ->where('due_at', '<=', $now->copy()->addHours(168))
            ->get()
            ->filter(fn (Homework $h) => $h->due_at->lte($now->copy()->addHours($h->remind_hours)));

        $queued = 0;

        foreach ($homeworks as $hw) {
            $subs = HomeworkSubmission::where('homework_id', $hw->id)->get()->keyBy('student_id');
            $when = Jalali::format($hw->due_at).' ساعت '.$hw->due_at->format('H:i');

            foreach ($hw->targetedStudents()->get() as $student) {
                $sub = $subs->get($student->id);
                if ($sub && in_array($sub->status, ['submitted', 'reviewed'], true)) {
                    continue;
                }

                $body = "یادآوری: تکلیف «{$hw->title}» درس {$hw->subject?->name} تا {$when} باید تحویل داده شود.";
                $base = ['school_id' => $hw->school_id, 'channel' => 'sms', 'subject' => 'یادآوری تکلیف', 'body' => $body, 'topic' => 'homework'];

                if ($student->mobile) {
                    $queued += (int) Notifier::queue($base + [
                        'recipient_type' => 'student', 'recipient_id' => $student->id, 'recipient_name' => $student->full_name,
                        'recipient_mobile' => $student->mobile, 'dedupe_key' => "hw:{$hw->id}:s{$student->id}",
                    ]);
                }

                foreach ($student->guardians()->wherePivot('receive_sms', true)->whereNotNull('mobile')->get() as $guardian) {
                    $queued += (int) Notifier::queue($base + [
                        'recipient_type' => 'guardian', 'recipient_id' => $guardian->id, 'recipient_name' => $guardian->full_name,
                        'recipient_mobile' => $guardian->mobile, 'dedupe_key' => "hw:{$hw->id}:s{$student->id}:g{$guardian->id}",
                    ]);
                }
            }
        }

        $this->info("اعلان‌های جدید صف‌شده: {$queued}");

        return self::SUCCESS;
    }
}
