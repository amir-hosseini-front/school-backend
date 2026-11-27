<?php

// ماژول نهم: برنامه هفتگی و زمان‌بندی
return [
    'name' => 'Timetable',
    'permissions' => ['timetable.view', 'timetable.manage', 'timetable.own', 'timetable.study'],
    'roles' => [
        // مدیر و معاون برنامه را می‌سازند و تغییر می‌دهند
        'admin' => ['timetable.view', 'timetable.manage'],
        'deputy' => ['timetable.view', 'timetable.manage'],
        // معلم: برنامه همه کلاس‌ها را می‌بیند و برنامه شخصی خودش را دارد
        'teacher' => ['timetable.view', 'timetable.own'],
        // دانش‌آموز: برنامه شخصی و برنامه مطالعه فردی
        'student' => ['timetable.own', 'timetable.study'],
    ],
];
