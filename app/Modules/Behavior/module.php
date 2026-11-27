<?php

// ماژول چهاردهم: انضباط، مشاوره و امور تربیتی
return [
    'name' => 'Behavior',
    'permissions' => [
        'behavior.view', 'behavior.record', 'behavior.manage', 'behavior.own',
        'counseling.view', 'counseling.manage',
    ],
    'roles' => [
        'admin' => ['*'],
        // معاون: ثبت و مدیریت رویدادها + مشاهدهٔ پرونده‌ها (بدون یادداشت محرمانه)
        'deputy' => ['behavior.view', 'behavior.record', 'behavior.manage', 'counseling.view'],
        // معلم: ثبت رویداد برای دانش‌آموزان
        'teacher' => ['behavior.view', 'behavior.record'],
        // مشاور: مدیریت کامل پرونده‌ها، جلسات و برنامه‌های اصلاح رفتار
        'counselor' => ['behavior.view', 'behavior.record', 'behavior.manage', 'counseling.view', 'counseling.manage'],
        // دانش‌آموز و ولی: مشاهدهٔ رفتار قابل نمایش خود/فرزند
        'student' => ['behavior.own'],
        'guardian' => ['behavior.own'],
    ],
];
