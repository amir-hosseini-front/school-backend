<?php

// ماژول هشتم: آزمون آنلاین و بانک سؤال
return [
    'name' => 'OnlineExam',
    'permissions' => ['exams.view', 'exams.record', 'exams.manage', 'exams.take'],
    'roles' => [
        // مدیر و معاون همه آزمون‌ها و بانک سؤال مدرسه را می‌بینند و مدیریت می‌کنند
        'admin' => ['exams.view', 'exams.record', 'exams.manage'],
        'deputy' => ['exams.view', 'exams.record', 'exams.manage'],
        'teacher' => ['exams.view', 'exams.record'],
        'student' => ['exams.take'],
    ],
];
