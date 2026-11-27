<?php

namespace App\Console\Commands;

use App\Modules\Security\Models\SecurityBackup;
use App\Modules\Security\Support\BackupService;
use Illuminate\Console\Command;

class SecurityRestore extends Command
{
    protected $signature = 'security:restore {id : شمارهٔ پشتیبان (php artisan tinker یا بخش پشتیبان‌گیری)} {--force : بدون پرسش}';

    protected $description = 'بازیابی پایگاه‌داده از یک پشتیبان (ابتدا از وضعیت فعلی پشتیبان ایمنی می‌گیرد)';

    public function handle(): int
    {
        $b = SecurityBackup::query()->find((int) $this->argument('id'));
        if (! $b) {
            $this->error('پشتیبان پیدا نشد.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('همهٔ جدول‌های پایگاه‌داده با نسخهٔ «'.$b->name.'» جایگزین می‌شود. ادامه می‌دهید؟')) {
            return self::SUCCESS;
        }

        try {
            $pre = BackupService::restore($b);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('بازیابی انجام شد. پشتیبان ایمنی پیش از بازیابی: شمارهٔ '.$pre->id);

        return self::SUCCESS;
    }
}
