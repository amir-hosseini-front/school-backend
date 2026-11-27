<?php

namespace App\Console\Commands;

use App\Modules\VirtualClass\Models\Session;
use App\Modules\VirtualClass\Support\VcNotifier;
use Illuminate\Console\Command;

/** یادآوری ۱۵ دقیقه قبل از جلسه + پایان خودکار جلسه‌هایی که معلم فراموش کرده ببندد */
class VcTick extends Command
{
    protected $signature = 'vc:tick';

    protected $description = 'یادآوری و پایان خودکار کلاس‌های آنلاین';

    public function handle(): int
    {
        $reminded = 0;
        Session::withoutGlobalScopes()->where('status', 'scheduled')->whereNull('reminded_at')
            ->whereBetween('starts_at', [now(), now()->addMinutes(15)])->get()
            ->each(function (Session $s) use (&$reminded) {
                $s->forceFill(['reminded_at' => now()])->save();
                VcNotifier::announce($s, 'یادآوری کلاس آنلاین');
                $reminded++;
            });

        $ended = Session::withoutGlobalScopes()->where('status', 'live')->where('ends_at', '<', now()->subHours(2))->update(['status' => 'ended', 'ended_at' => now()]);
        $this->info("یادآوری: {$reminded} — پایان خودکار: {$ended}");

        return self::SUCCESS;
    }
}
