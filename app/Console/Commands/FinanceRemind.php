<?php

namespace App\Console\Commands;

use App\Modules\Finance\Support\FinanceNotifier;
use Illuminate\Console\Command;

/** یادآوری سررسید اقساط شهریه به والدین (فقط در صف پیامک) */
class FinanceRemind extends Command
{
    protected $signature = 'finance:remind {--days=3 : چند روز قبل از سررسید یادآوری شود}';

    protected $description = 'صف‌کردن یادآوری اقساط شهریه نزدیک سررسید یا معوق';

    public function handle(): int
    {
        $count = FinanceNotifier::remind((int) $this->option('days'));
        $this->info("یادآوری شهریه صف‌شده: {$count}");

        return self::SUCCESS;
    }
}
