<?php

/*
 | تنظیمات پیش‌فرض ماژول بیستم: امنیت، نقش‌ها و مدیریت دسترسی.
 | مقدارهایی که مدیر از داخل سامانه («امنیت ← تنظیمات») تغییر می‌دهد در جدول security_settings ذخیره می‌شود
 | و روی همین پیش‌فرض‌ها اعمال می‌گردد.
 */
return [
    'defaults' => [
        'password' => ['min_length' => 8, 'require_mixed' => false, 'require_number' => true, 'max_age_days' => 0],
        // قفل حساب: پس از max_attempts ورود ناموفق در window_minutes، ورود تا lock_minutes بسته می‌شود
        'lockout' => ['max_attempts' => 5, 'window_minutes' => 15, 'lock_minutes' => 15, 'ip_max_attempts' => 30],
        // نقش‌هایی که احراز هویت دومرحله‌ای برایشان اجباری است (مثلاً ['admin','deputy'])
        'two_factor' => ['required_roles' => []],
        // 0 = نامحدود
        'session' => ['idle_timeout_minutes' => 0, 'max_sessions' => 0, 'token_lifetime_days' => 0],
        'alerts' => ['suspicious_login' => true, 'notify_admins' => true],
        'downloads' => ['restrict' => false, 'max_per_hour' => 60, 'max_per_day' => 300, 'log' => true],
        'confidential' => ['enforce' => false, 'log_views' => true],
        // allowed: مدیر کل سامانه آزادانه وارد مدرسه می‌شود | grant_required: فقط با مجوز موقت مدیر مدرسه
        'system_access' => ['mode' => 'allowed'],
        'retention' => ['login_logs_days' => 365, 'events_days' => 730, 'report_runs_days' => 180, 'sessions_days' => 90],
        // فقط در تنظیمات سراسری (کل سامانه) اثر دارد
        'backup' => ['auto' => true, 'hour' => 2, 'keep' => 14],
        // فراموشی رمز با کد پیامکی؛ سراسری (قبل از ورود مدرسهٔ کاربر معلوم نیست)
        'recovery' => ['enabled' => true, 'code_minutes' => 10],
    ],

    // مسیرهایی که «دانلود/خروجی» حساب می‌شوند (برای ثبت و محدودیت تعداد)
    'download_patterns' => ['*/export', '*/export/*', '*/download', '*/pdf', '*/import-template'],

    // مسیرهای پرونده‌های محرمانه: نوع منبع => الگوهای مسیر (اولین پارامتر مسیر = شناسهٔ منبع)
    'confidential_routes' => [
        'student_medical' => ['*/students/*/medical'],
    ],
    'confidential_types' => [
        'student_medical' => 'پرونده پزشکی دانش‌آموز',
        'counseling' => 'پرونده مشاوره',
        'discipline' => 'پرونده انضباطی',
        'staff_file' => 'پرونده پرسنلی',
        'other' => 'سایر',
    ],
    // این نقش‌ها نیازی به مجوز ویژه برای پرونده محرمانه ندارند (فقط در حالت اجباری)
    'confidential_bypass_roles' => ['admin'],

    /*
     | مدل‌هایی که محدودیت کلاس/درس/پایهٔ کاربر روی همهٔ کوئری‌هایشان (فهرست، نمایش، ویرایش، حذف) اعمال می‌شود.
     | نوع محدودیت => ستون. مدل‌های دیگر را می‌توانید همین‌جا اضافه کنید.
     */
    'scoped_models' => [
        \App\Modules\Students\Models\Student::class => ['classroom' => 'current_classroom_id', 'grade' => 'current_grade_id'],
        \App\Modules\Classbook\Models\ClassSession::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\Classbook\Models\ClassActivity::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\Classbook\Models\CurriculumItem::class => ['subject' => 'subject_id', 'grade' => 'grade_id'],
        \App\Modules\Attendance\Models\DailyAttendance::class => ['classroom' => 'classroom_id'],
        \App\Modules\Grades\Models\Exam::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\Homework\Models\Homework::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\OnlineExam\Models\Exam::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\Timetable\Models\Slot::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
        \App\Modules\VirtualClass\Models\Session::class => ['classroom' => 'classroom_id', 'subject' => 'subject_id'],
    ],
    // پارامترهای درخواست که با محدودیت کاربر سنجیده می‌شوند (ثبت/ویرایش/فیلتر خارج از محدوده = ۴۰۳)
    'scoped_params' => [
        'classroom' => ['classroom_id', 'current_classroom_id'],
        'subject' => ['subject_id', 'subject_ids'],
        'grade' => ['grade_id', 'current_grade_id'],
    ],

    // مدل‌هایی که تاریخچهٔ تغییراتشان (audit_logs) قابل مشاهده و بازگردانی است
    'versioned_models' => [
        'student' => ['class' => \App\Modules\Students\Models\Student::class, 'label' => 'دانش‌آموز'],
        'staff' => ['class' => \App\Modules\Staff\Models\Staff::class, 'label' => 'کارمند / معلم'],
        'guardian' => ['class' => \App\Modules\Students\Models\Guardian::class, 'label' => 'ولی'],
    ],
    // ستون‌هایی که هیچ‌وقت با بازگردانی نسخه تغییر نمی‌کنند
    'version_protected' => ['id', 'school_id', 'user_id', 'qr_token', 'photo_path', 'created_at', 'updated_at'],

    'weak_passwords' => ['password', '12345678', '123456789', '1234567890', 'qwerty123', '11111111', '00000000', 'abcd1234', 'iloveyou', 'password1'],

    'backup' => [
        'disk' => 'local',
        'dir' => 'security/backups',
        // جدول‌های موقت و نشست‌ها در پشتیبان نمی‌آیند (با بازیابی، کاربران از سامانه خارج نمی‌شوند)
        'exclude_tables' => ['security_backups', 'security_sessions', 'personal_access_tokens', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'],
        'rows_per_insert' => 200,
    ],

    'labels' => [
        'modules' => [
            'structure' => 'ساختار مدرسه', 'students' => 'دانش‌آموزان', 'staff' => 'معلمان و کارکنان', 'payroll' => 'حقوق و دستمزد',
            'classbook' => 'دفتر کلاسی', 'attendance' => 'حضور و غیاب', 'grades' => 'نمرات و کارنامه', 'homework' => 'تکالیف',
            'exams' => 'آزمون آنلاین', 'timetable' => 'برنامه هفتگی', 'comms' => 'ارتباطات', 'portal' => 'پنل دانش‌آموز و والدین',
            'vc' => 'کلاس آنلاین', 'content' => 'محتوای آموزشی', 'library' => 'کتابخانه', 'behavior' => 'انضباط', 'counseling' => 'مشاوره',
            'finance' => 'مالی و شهریه', 'services' => 'سرویس و خدمات جانبی', 'inventory' => 'انبار و دارایی‌ها',
            'workflow' => 'اداری و گردش کار', 'reports' => 'گزارش‌ها و داشبورد', 'security' => 'امنیت و دسترسی',
        ],
        'actions' => [
            'view' => 'مشاهده', 'manage' => 'مدیریت', 'record' => 'ثبت', 'approve' => 'تأیید', 'create' => 'ایجاد', 'edit' => 'ویرایش',
            'delete' => 'حذف', 'export' => 'خروجی', 'send' => 'ارسال', 'inbox' => 'صندوق پیام', 'ticket' => 'تیکت', 'medical' => 'اطلاعات پزشکی',
            'leave.approve' => 'تأیید مرخصی', 'evaluate' => 'ارزیابی', 'pay' => 'پرداخت', 'submit' => 'تحویل', 'take' => 'شرکت در آزمون',
            'study' => 'مطالعه', 'own' => 'موارد خودی', 'request' => 'درخواست', 'join' => 'ورود به کلاس', 'teach' => 'برگزاری کلاس',
            'student' => 'پنل دانش‌آموز', 'guardian' => 'پنل والدین', 'transport' => 'سرویس', 'allergies' => 'حساسیت‌ها', 'use' => 'استفاده',
            'finance' => 'گزارش مالی', 'roles' => 'نقش‌ها و دسترسی‌ها', 'users' => 'حساب کاربران', 'logs' => 'سوابق', 'settings' => 'تنظیمات',
            'backup' => 'پشتیبان‌گیری', 'restore' => 'بازیابی', 'confidential' => 'پرونده‌های محرمانه',
        ],
        'roles' => [
            'admin' => 'مدیر', 'deputy' => 'معاون', 'teacher' => 'معلم', 'student' => 'دانش‌آموز', 'guardian' => 'ولی',
            'accountant' => 'حسابدار', 'counselor' => 'مشاور',
        ],
    ],
];
