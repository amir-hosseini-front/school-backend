<?php

// ماژول سیزدهم: محتوای آموزشی و کتابخانه دیجیتال
return [
    'name' => 'Content',
    'permissions' => ['content.view', 'content.manage', 'content.study', 'library.view', 'library.manage'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['content.view', 'content.manage', 'library.view', 'library.manage'],
        // معلم: ساخت و مدیریت محتوای خودش + مشاهده کتابخانه
        'teacher' => ['content.view', 'content.manage', 'library.view'],
        // دانش‌آموز و ولی: مطالعه منابع و رزرو کتاب
        'student' => ['content.view', 'content.study'],
        'guardian' => ['content.view', 'content.study'],
    ],
];
