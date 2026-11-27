<?php

namespace App\Console\Commands;

use App\Modules\Security\Models\SecurityBackup;
use App\Modules\Security\Support\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * به‌روزرسانی امن بدون از دست رفتن داده:
 * بررسی → پشتیبان رمزشدهٔ «pre_update» → حالت تعمیر → migrate → مجوزها → پاک‌کردن کش → خروج از حالت تعمیر.
 * اگر مرحله‌ای شکست بخورد، سامانه از حالت تعمیر خارج می‌شود (یا با --rollback بازیابی از همان پشتیبان انجام می‌شود).
 */
class AppUpdate extends Command
{
    protected $signature = 'app:update {--rollback : در صورت شکست، پایگاه‌داده را از پشتیبان همین اجرا برگردان} {--skip-backup : (توصیه نمی‌شود) بدون پشتیبان} {--no-seed : PermissionSeeder اجرا نشود}';

    protected $description = 'به‌روزرسانی امن: پشتیبان، migrate، مجوزها، پاک‌سازی کش';

    public function handle(): int
    {
        $this->info('۱) بررسی پیش‌نیازها…');
        try {
            DB::select('select 1');
        } catch (\Throwable $e) {
            $this->error('اتصال به پایگاه‌داده برقرار نیست: '.$e->getMessage());

            return self::FAILURE;
        }
        $free = @disk_free_space(storage_path());
        if ($free !== false && $free < 300 * 1048576) {
            $this->error('فضای آزاد دیسک کمتر از ۳۰۰ مگابایت است؛ ابتدا فضا آزاد کنید.');

            return self::FAILURE;
        }

        $backup = null;
        if (! $this->option('skip-backup')) {
            $this->info('۲) پشتیبان رمزشده پیش از به‌روزرسانی…');
            $backup = BackupService::create('pre_update');
            if ($backup->status !== 'ok') {
                $this->error('پشتیبان‌گیری ناموفق بود ('.$backup->error.'). به‌روزرسانی انجام نشد و هیچ تغییری داده نشد.');

                return self::FAILURE;
            }
            $this->line('   پشتیبان #'.$backup->id.' ('.$backup->name.') ساخته شد.');
        } else {
            $this->warn('۲) پشتیبان رد شد (--skip-backup).');
        }

        $this->info('۳) حالت تعمیر…');
        Artisan::call('down', ['--retry' => 60]);

        try {
            $this->info('۴) migrate…');
            Artisan::call('migrate', ['--force' => true]);
            $this->line(trim(Artisan::output()));

            if (! $this->option('no-seed')) {
                $this->info('۵) به‌روزرسانی مجوزها…');
                Artisan::call('db:seed', ['--class' => 'PermissionSeeder', '--force' => true]);
            }

            $this->info('۶) پاک‌سازی کش…');
            foreach (['optimize:clear', 'event:clear'] as $c) {
                Artisan::call($c);
            }
        } catch (\Throwable $e) {
            $this->error('به‌روزرسانی شکست خورد: '.$e->getMessage());
            if ($backup && $this->option('rollback')) {
                $this->warn('بازگردانی از پشتیبان #'.$backup->id.'…');
                try {
                    BackupService::restore(SecurityBackup::findOrFail($backup->id));
                    $this->info('پایگاه‌داده به حالت قبل برگشت.');
                } catch (\Throwable $r) {
                    $this->error('بازگردانی هم ناموفق بود: '.$r->getMessage());
                }
            } elseif ($backup) {
                $this->line('برای بازگردانی: php artisan security:restore '.$backup->id);
            }
            Artisan::call('up');

            return self::FAILURE;
        }

        Artisan::call('up');
        $this->info('انجام شد. سامانه دوباره در دسترس است.');
        if ($backup) {
            $this->line('پشتیبان پیش از به‌روزرسانی (#'.$backup->id.') نگه داشته می‌شود؛ پس از اطمینان می‌توانید از صفحهٔ پشتیبان‌گیری حذفش کنید.');
        }

        return self::SUCCESS;
    }
}
