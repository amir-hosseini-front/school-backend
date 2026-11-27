<?php

// ماژول ششم: نمرات، ارزشیابی و کارنامه
return [
    'name' => 'Grades',
    'permissions' => ['grades.view', 'grades.record', 'grades.approve', 'grades.manage'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['*'],
        // معلم برای کلاس‌ها و درس‌های تخصیص‌یافته به خودش آزمون می‌سازد و نمره ثبت می‌کند
        'teacher' => ['grades.view', 'grades.record'],
    ],
];
