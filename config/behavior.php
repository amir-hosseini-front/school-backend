<?php

/*
 | تنظیمات ماژول انضباط، مشاوره و امور تربیتی
 */
return [
    // پنجرهٔ تحلیل ریسک (روز)
    'risk' => [
        'window_days' => (int) env('BEHAVIOR_RISK_DAYS', 30),
        'unexcused_high' => 3,     // غیبت غیرموجه در بازه
        'absences_medium' => 5,    // کل غیبت در بازه
        'warnings_high' => 3,      // تذکر/تخلف در بازه
        'grade_drop_medium' => 2,  // افت میانگین (از ۲۰)
        'overdue_medium' => 3,     // تکالیف عقب‌افتاده
    ],
];
