<?php

// ماژول دوم: مدیریت دانش‌آموزان (وابسته به ماژول Structure)
return [
    'name' => 'Students',
    'permissions' => ['students.view', 'students.manage', 'students.medical'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['*'],
        'teacher' => ['students.view'],
        'accountant' => ['students.view'],
    ],
];
