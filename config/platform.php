<?php

return [
    'defaults' => [
        // محدودیت آپلود: حداکثر حجم هر فایل (مگابایت) و پسوندهای مجاز (خالی = همهٔ پسوندهای غیرخطرناک)
        'uploads' => ['max_mb' => 5, 'allowed_ext' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip', 'mp3', 'mp4']],
        // واحد نمایش مبلغ‌ها در صفحه‌هایی که از فیلتر money استفاده می‌کنند: toman | rial (مقدارهای ذخیره‌شده ریال هستند)
        'display' => ['currency' => 'rial'],
        'errors' => ['retention_days' => 30],
        'notifications' => ['retention_days' => 90],
    ],
    // پسوندهای همیشه ممنوع، حتی اگر مدیر مجاز کند
    'blocked_ext' => ['php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'exe', 'sh', 'bat', 'cmd', 'com', 'scr', 'msi', 'dll', 'jar', 'js', 'mjs', 'html', 'htm', 'svg', 'htaccess'],
    // اعلان‌هایی با این موضوع علاوه بر زنگوله پیامک هم می‌شوند (اگر کاربر پیامک را نخواسته باشد، نه)
    'sms_topics' => ['security', 'urgent'],
    // پاسخ درخواست‌های دارای Idempotency-Key (همگام‌سازی آفلاین) این‌قدر ساعت نگه داشته می‌شود
    'idempotency_hours' => 24,
];
