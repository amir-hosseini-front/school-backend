<?php

// ماژول بیستم: امنیت، نقش‌ها و مدیریت دسترسی
return [
    'name' => 'Security',
    'permissions' => [
        'security.view', 'security.roles', 'security.users', 'security.logs',
        'security.settings', 'security.backup', 'security.restore', 'security.confidential', 'security.versions',
    ],
    'roles' => [
        'admin' => ['*'],
        // معاون: فقط مشاهدهٔ وضعیت امنیتی و سوابق؛ مدیریت نقش و تنظیمات با مدیر است
        'deputy' => ['security.view', 'security.logs'],
    ],
];
