<?php

namespace App\Console\Commands;

use App\Modules\OnlineExam\Models\ExamAttempt;
use App\Modules\OnlineExam\Support\ExamEngine;
use Illuminate\Console\Command;

/** ثبت نهایی خودکار آزمون‌هایی که مهلتشان تمام شده ولی دانش‌آموز دکمه پایان را نزده (قطع اینترنت، بستن مرورگر) */
class ExamsFinalize extends Command
{
    protected $signature = 'exams:finalize';

    protected $description = 'ثبت نهایی و تصحیح خودکار آزمون‌های آنلاین منقضی‌شده';

    public function handle(): int
    {
        $count = 0;

        ExamAttempt::where('status', 'in_progress')
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now()->subSeconds(ExamEngine::GRACE_SECONDS))
            ->orderBy('id')
            ->chunkById(100, function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    ExamEngine::finalize($attempt, true);
                    $count++;
                }
            });

        $this->info("آزمون‌های ثبت‌شده خودکار: {$count}");

        return self::SUCCESS;
    }
}
