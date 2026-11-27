<?php

// ماژول دوازدهم: کلاس آنلاین و آموزش مجازی
return [
    'name' => 'VirtualClass',
    'permissions' => ['vc.manage', 'vc.teach', 'vc.join'],
    'roles' => [
        'admin' => ['vc.manage', 'vc.teach'],
        'deputy' => ['vc.manage', 'vc.teach'],
        'teacher' => ['vc.teach'],
        'student' => ['vc.join'],
    ],
];
