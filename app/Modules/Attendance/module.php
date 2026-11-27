<?php

// ماژول پنجم: حضور و غیاب دانش‌آموزان و کارکنان (روزانه)، موجه‌سازی، هشدار و گزارش
return [
    'name' => 'Attendance',
    'permissions' => ['attendance.view', 'attendance.record', 'attendance.manage'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['*'],
        // معلم برای کلاس‌هایی که به او تخصیص داده شده ثبت و مشاهده می‌کند
        'teacher' => ['attendance.view', 'attendance.record'],
    ],
];
