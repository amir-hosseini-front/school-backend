<?php

/*
 | تنظیمات ماژول محتوا و کتابخانه
 */
return [
    // مدت پیش‌فرض امانت (روز)
    'loan_days' => (int) env('LIBRARY_LOAN_DAYS', 14),

    // حداکثر تمدید مجاز
    'max_renewals' => (int) env('LIBRARY_MAX_RENEWALS', 2),

    // جریمه دیرکرد هر روز (ریال)
    'fine_per_day' => (int) env('LIBRARY_FINE_PER_DAY', 5000),
];
