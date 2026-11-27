<?php

// ماژول هفدهم: انبار و دارایی‌ها
return [
    'name' => 'Inventory',
    'permissions' => ['inventory.view', 'inventory.manage', 'inventory.request'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['inventory.view', 'inventory.manage', 'inventory.request'],
        // حسابدار: مشاهدهٔ اموال، هزینه‌ها و استهلاک
        'accountant' => ['inventory.view', 'inventory.request'],
        // معلم: اموال تحویلی خود، درخواست تعمیر و خرید
        'teacher' => ['inventory.request'],
    ],
];
