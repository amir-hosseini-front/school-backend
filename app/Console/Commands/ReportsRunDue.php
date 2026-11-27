<?php

namespace App\Console\Commands;

use App\Modules\Reports\Models\ReportSchedule;
use App\Modules\Reports\Support\ScheduleRunner;
use Illuminate\Console\Command;

/** اجرای گزارش‌های زمان‌بندی‌شدهٔ سررسیدرسیده (ساعتی) */
class ReportsRunDue extends Command
{
    protected $signature = 'reports:run-due {--force : همهٔ زمان‌بندی‌های فعال را بدون توجه به سررسید اجرا کن}';

    protected $description = 'تولید و ارسال گزارش‌های زمان‌بندی‌شده';

    public function handle(): int
    {
        $ran = 0;
        foreach (ReportSchedule::withoutGlobalScopes()->where('is_active', true)->get() as $s) {
            if ($this->option('force') || ScheduleRunner::due($s)) {
                ScheduleRunner::execute($s);
                $ran++;
            }
        }
        $this->info("گزارش‌های اجراشده: {$ran}");

        return self::SUCCESS;
    }
}
