<?php

namespace App\Console\Commands;

use App\Modules\Comms\Models\Broadcast;
use App\Modules\Comms\Models\Survey;
use App\Modules\Comms\Support\Dispatcher;
use Illuminate\Console\Command;

/** ارسال پیام‌های زمان‌بندی‌شده‌ای که موعدشان رسیده + بستن خودکار نظرسنجی‌های منقضی */
class CommsDispatch extends Command
{
    protected $signature = 'comms:dispatch';

    protected $description = 'ارسال پیام‌های زمان‌بندی‌شده و بستن نظرسنجی‌های منقضی';

    public function handle(): int
    {
        $sent = 0;
        Broadcast::withoutGlobalScopes()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->orderBy('id')
            ->chunkById(50, function ($list) use (&$sent) {
                foreach ($list as $b) {
                    if (Dispatcher::send($b) >= 0) {
                        $sent++;
                    }
                }
            });

        $closed = Survey::withoutGlobalScopes()->where('status', 'open')->whereNotNull('closes_at')->where('closes_at', '<=', now())->update(['status' => 'closed']);
        $this->info("پیام ارسال‌شده: {$sent} — نظرسنجی بسته‌شده: {$closed}");

        return self::SUCCESS;
    }
}
