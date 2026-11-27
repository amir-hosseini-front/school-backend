<?php

// ماژول اول: مدیریت ساختار مدرسه
return [
    'name' => 'Structure',
    'permissions' => ['structure.view', 'structure.manage'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['*'],
        'teacher' => ['structure.view'],
        'accountant' => ['structure.view'],
    ],
];
