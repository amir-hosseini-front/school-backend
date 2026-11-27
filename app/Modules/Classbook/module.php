<?php

// ماژول چهارم: دفتر کلاسی هوشمند (جلسات درس، حضور در جلسه، یادداشت، فعالیت، پیوست، برنامه مصوب، گزارش)
return [
    'name' => 'Classbook',
    'permissions' => ['classbook.view', 'classbook.record', 'classbook.manage'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['*'],
        // معلم فقط جلسات و دانش‌آموزان کلاس‌های خودش را می‌بیند و ثبت می‌کند
        'teacher' => ['classbook.view', 'classbook.record'],
    ],
];
