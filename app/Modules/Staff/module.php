<?php

// ماژول سوم (بخش اول): پرونده پرسنلی، مدارک، تخصیص تدریس، مسئولیت‌ها، آموزش‌ها، مرخصی و جانشین
return [
    'name' => 'Staff',
    'permissions' => ['staff.view', 'staff.manage', 'staff.leave.approve', 'staff.evaluate'],
    'roles' => [
        // اطلاعات پرسنلی حساس است؛ فقط مدیر و معاون. حسابدار برای حقوق، فقط مشاهده فهرست کارکنان.
        'admin' => ['*'],
        'deputy' => ['*'],
        'accountant' => ['staff.view'],
    ],
];
