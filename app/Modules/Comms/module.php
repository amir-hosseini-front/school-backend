<?php

// ماژول دهم: ارتباطات و اطلاع‌رسانی
return [
    'name' => 'Comms',
    'permissions' => ['comms.view', 'comms.send', 'comms.manage', 'comms.inbox', 'comms.ticket'],
    'roles' => [
        // مدیر و معاون: همه‌چیز (اطلاعیه رسمی، تنظیمات، قالب‌ها، نظرسنجی، تیکت‌ها)
        'admin' => ['comms.view', 'comms.send', 'comms.manage', 'comms.inbox', 'comms.ticket'],
        'deputy' => ['comms.view', 'comms.send', 'comms.manage', 'comms.inbox', 'comms.ticket'],
        // معلم: پیام به کلاس‌های خودش، گفتگو با والدین، جلسه ملاقات
        'teacher' => ['comms.view', 'comms.send', 'comms.inbox'],
        // دانش‌آموز و ولی: صندوق پیام، گفتگو (طبق تنظیمات)، تیکت، نظرسنجی و رزرو جلسه
        'student' => ['comms.inbox', 'comms.ticket'],
        'guardian' => ['comms.inbox', 'comms.ticket'],
    ],
];
