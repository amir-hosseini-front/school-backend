<?php

namespace App\Support;

final class Digits
{
    private const MAP = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** تبدیل ارقام فارسی/عربی به لاتین */
    public static function toLatin(?string $value): ?string
    {
        return $value === null ? null : strtr($value, self::MAP);
    }

    /** ارقام مقادیر رشته‌ای کلیدهای مشخص‌شده را لاتین می‌کند */
    public static function normalize(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = trim(self::toLatin($data[$key]));
            }
        }

        return $data;
    }
}
