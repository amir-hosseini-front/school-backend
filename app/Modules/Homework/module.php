<?php

// ماژول هفتم: تکالیف و تمرین‌ها
return [
    'name' => 'Homework',
    'permissions' => ['homework.view', 'homework.record', 'homework.manage', 'homework.submit'],
    'roles' => [
        // مدیر و معاون همه تکالیف را می‌بینند و گزارش می‌گیرند (ارسال پاسخ فقط برای دانش‌آموز است)
        'admin' => ['homework.view', 'homework.record', 'homework.manage'],
        'deputy' => ['homework.view', 'homework.record', 'homework.manage'],
        'teacher' => ['homework.view', 'homework.record'],
        'student' => ['homework.submit'],
    ],
];
