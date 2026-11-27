<?php

// ماژول نوزدهم: گزارش‌ها و داشبورد مدیریتی
return [
    'name' => 'Reports',
    'permissions' => [
        'reports.view', 'reports.finance', 'reports.manage',
    ],
    'roles' => [
        'admin' => ['*'],
        // معاون: داشبورد و گزارش‌های آموزشی/اداری + تعریف شاخص‌ها و گزارش‌های زمان‌بندی‌شده (بدون گزارش حقوق و مالی)
        'deputy' => ['reports.view', 'reports.manage'],
        // حسابدار: گزارش‌های مالی و حقوق و دستمزد
        'accountant' => ['reports.finance'],
    ],
];
