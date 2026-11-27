<?php

/*
 | تنظیمات درگاه پرداخت.
 | PAYMENT_DRIVER=simulated → پرداخت بدون درگاه واقعی (برای توسعه/آزمایش)
 | PAYMENT_DRIVER=zarinpal  → درگاه زرین‌پال (نیاز به ZARINPAL_MERCHANT_ID)
 */
return [
    'driver' => env('PAYMENT_DRIVER', 'simulated'),

    // آدرس بازگشت از درگاه (باید از بیرون قابل دسترسی باشد)
    'callback_url' => env('PAYMENT_CALLBACK_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/api/v1/finance/pay/callback'),

    // آدرسی که کاربر پس از پرداخت به آن برگردانده می‌شود (فرانت)
    'return_url' => env('PAYMENT_RETURN_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/parent/fees'),

    'zarinpal' => [
        'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
        'sandbox' => (bool) env('ZARINPAL_SANDBOX', true),
        'request_url' => env('ZARINPAL_REQUEST_URL', 'https://payment.zarinpal.com/pg/v4/payment/request.json'),
        'verify_url' => env('ZARINPAL_VERIFY_URL', 'https://payment.zarinpal.com/pg/v4/payment/verify.json'),
        'start_url' => env('ZARINPAL_START_URL', 'https://payment.zarinpal.com/pg/StartPay/'),
        'timeout' => (int) env('ZARINPAL_TIMEOUT', 15),
    ],
];
