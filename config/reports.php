<?php

/*
 | تنظیمات ماژول گزارش‌ها و داشبورد مدیریتی
 */
return [
    // مدت نگهداری نتیجهٔ کش‌شدهٔ داشبورد (ثانیه)
    'dashboard_cache_seconds' => (int) env('REPORTS_DASHBOARD_CACHE', 300),
    // سقف ردیف خروجی هر گزارش
    'max_rows' => 2000,
    // آستانه‌های تحلیل ریسک از config/behavior.php (در صورت نبود، مقادیر پیش‌فرض)
    'risk_defaults' => [
        'unexcused_high' => 3, 'absences_medium' => 5, 'warnings_high' => 3, 'grade_drop_medium' => 2, 'overdue_medium' => 3,
    ],
    // ساعت پیش‌فرض ارسال گزارش‌های زمان‌بندی‌شده
    'schedule_hour' => 7,
];
