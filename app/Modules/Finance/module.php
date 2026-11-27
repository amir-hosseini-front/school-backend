<?php

// ماژول پانزدهم: مدیریت مالی و شهریه
return [
    'name' => 'Finance',
    'permissions' => ['finance.view', 'finance.manage', 'finance.pay'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['finance.view'],
        // حسابدار: مدیریت کامل تعرفه، شهریه، پرداخت و هزینه
        'accountant' => ['finance.view', 'finance.manage'],
        // والدین و دانش‌آموز: مشاهده بدهی و پرداخت آنلاین
        'guardian' => ['finance.pay'],
        'student' => ['finance.pay'],
    ],
];
