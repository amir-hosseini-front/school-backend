<?php

namespace App\Console\Commands;

use App\Modules\Platform\Support\PSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PlatformPrune extends Command
{
    protected $signature = 'platform:prune';

    protected $description = 'پاک‌سازی خطاهای قدیمی، اعلان‌های خوانده‌شدهٔ قدیمی و کلیدهای فضای ذخیره';

    public function handle(): int
    {
        $cfg = PSettings::for(null);
        $e = DB::table('platform_error_logs')->where('created_at', '<', now()->subDays((int) $cfg['errors']['retention_days']))->delete();
        $n = DB::table('platform_notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays((int) $cfg['notifications']['retention_days']))->delete();
        $this->info("خطاها: $e | اعلان‌ها: $n");

        return self::SUCCESS;
    }
}
