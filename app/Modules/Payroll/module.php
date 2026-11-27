<?php

// ماژول حقوق و دستمزد (بخش دوم ماژول ۳): قرارداد، محاسبه ماهانه، فیش حقوقی
return [
    'name' => 'Payroll',
    'permissions' => ['payroll.view', 'payroll.manage'],
    'roles' => [
        'admin' => ['*'],
        'accountant' => ['*'],
    ],
];
