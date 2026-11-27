<?php

namespace App\Console\Commands;

use App\Modules\Security\Models\SecurityBackup as Backup;
use App\Modules\Security\Support\BackupService;
use App\Modules\Security\Support\Settings;
use Illuminate\Console\Command;

class SecurityBackup extends Command
{
    protected $signature = 'security:backup {--auto : فقط اگر طبق تنظیمات خودکار موعدش رسیده باشد}';

    protected $description = 'پشتیبان رمزشدهٔ کامل از پایگاه‌داده می‌گیرد';

    public function handle(): int
    {
        $kind = 'manual';
        if ($this->option('auto')) {
            $cfg = Settings::global()['backup'];
            if (empty($cfg['auto']) || now()->hour < (int) $cfg['hour']) {
                return self::SUCCESS;
            }
            if (Backup::query()->where('kind', 'auto')->where('status', 'ok')->whereDate('created_at', today())->exists()) {
                return self::SUCCESS;
            }
            $kind = 'auto';
        }

        $b = BackupService::create($kind);
        if ($b->status !== 'ok') {
            $this->error('پشتیبان‌گیری ناموفق: '.$b->error);

            return self::FAILURE;
        }
        $this->info('پشتیبان ساخته شد: '.$b->name.' ('.number_format($b->size / 1048576, 2).' MB, '.$b->rows_count.' ردیف)');

        return self::SUCCESS;
    }
}
