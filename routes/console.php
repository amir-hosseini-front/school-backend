<?php

use Illuminate\Support\Facades\Schedule;

// یادآوری سررسید تکالیف؛ روی سرور فقط یک cron لازم است:  * * * * * php /path/artisan schedule:run
Schedule::command('homework:remind')->hourly();

// ثبت نهایی خودکار آزمون‌های آنلاین منقضی‌شده
Schedule::command('exams:finalize')->everyMinute();

// ارسال پیام‌های زمان‌بندی‌شده
Schedule::command('comms:dispatch')->everyMinute();

// یادآوری و پایان خودکار کلاس‌های آنلاین
Schedule::command('vc:tick')->everyMinute();

// یادآوری سررسید اقساط شهریه به والدین
Schedule::command('finance:remind')->dailyAt('08:00');

// گزارش‌های زمان‌بندی‌شده (هر ساعت بررسی می‌شود)
Schedule::command('reports:run-due')->hourly();

// ماژول ۲۰ (امنیت): ضربان زمان‌بند، پشتیبان خودکار (طبق تنظیمات)، پاک‌سازی سوابق قدیمی
Schedule::call(fn () => cache()->put('security.heartbeat', now()->timestamp, 900))->everyMinute()->name('security-heartbeat');
Schedule::command('security:backup --auto')->hourly();
Schedule::command('security:prune')->dailyAt('03:30');

// ماژول ۲۱: پاک‌سازی خطاها و اعلان‌های قدیمی
Schedule::command('platform:prune')->dailyAt('03:45');

// ماژول ۱۸: یادآوری وظایف عقب‌افتاده و مجوزهای رو‌به‌انقضا
Schedule::command('workflow:remind')->dailyAt('08:00');
