<?php

// ماژول بیست‌ویکم: امکانات فنی و تجربه کاربری (اعلان‌ها، جست‌وجو، سلامت سامانه، فایل‌ها، آفلاین)
return [
    'name' => 'Platform',
    'permissions' => ['platform.health', 'platform.settings'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['platform.health'],
    ],
];
