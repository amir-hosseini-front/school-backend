<?php

// ماژول شانزدهم: سرویس، تغذیه و خدمات جانبی
return [
    'name' => 'Services',
    'permissions' => ['services.view', 'services.manage', 'services.transport', 'services.allergies', 'services.own'],
    'roles' => [
        'admin' => ['*'],
        // معاون: همه به‌جز own
        'deputy' => ['services.view', 'services.manage', 'services.transport', 'services.allergies'],
        // حسابدار: فقط مشاهده (هزینه‌ها)
        'accountant' => ['services.view'],
        // ولی و دانش‌آموز: سفارش غذا/بوفه، ثبت‌نام کلاس و اردو
        'student' => ['services.own'],
        'guardian' => ['services.own'],
    ],
];
