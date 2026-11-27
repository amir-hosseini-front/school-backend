<?php

return [
    // سرویس ویدئوکنفرانس داخلی: Jitsi Meet (رایگان و متن‌باز). برای مدرسه بهتر است سرور اختصاصی راه‌اندازی شود.
    'jitsi_domain' => env('VC_JITSI_DOMAIN', 'meet.jit.si'),
    // آدرس فرانت برای لینک داخل پیام‌ها (اختیاری): https://school.example.com
    'frontend_url' => env('VC_FRONTEND_URL'),
    // حداکثر حجم فایل ضبط (کیلوبایت)
    'max_recording_kb' => (int) env('VC_MAX_RECORDING_KB', 512000),
];
