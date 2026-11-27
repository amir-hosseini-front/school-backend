<?php

// ماژول یازدهم: پنل دانش‌آموز و والدین (به‌همراه درخواست‌ها، اردو و رضایت‌نامه، تنظیمات اعلان و سوابق ارتباط)
return [
    'name' => 'Portal',
    'permissions' => ['portal.student', 'portal.guardian', 'portal.manage', 'portal.request', 'portal.consent'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['portal.manage'],
        'teacher' => [],
        'student' => ['portal.student'],
        'guardian' => ['portal.guardian', 'portal.request', 'portal.consent'],
    ],
];
