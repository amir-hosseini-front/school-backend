<?php

namespace App\Modules\Security\Support;

/** تشخیص ساده و بدون وابستگی دستگاه و مرورگر از User-Agent */
final class Device
{
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;

        $platform = match (true) {
            stripos($ua, 'Windows') !== false => 'Windows',
            stripos($ua, 'Android') !== false => 'Android',
            preg_match('/iPhone|iPad|iPod/i', $ua) === 1 => 'iOS',
            stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS') !== false => 'macOS',
            stripos($ua, 'Linux') !== false => 'Linux',
            default => 'نامشخص',
        };

        $browser = match (true) {
            stripos($ua, 'Edg/') !== false => 'Edge',
            stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false => 'Opera',
            stripos($ua, 'SamsungBrowser') !== false => 'Samsung Internet',
            stripos($ua, 'Firefox/') !== false => 'Firefox',
            stripos($ua, 'Chrome/') !== false || stripos($ua, 'CriOS') !== false => 'Chrome',
            stripos($ua, 'Safari/') !== false => 'Safari',
            default => 'نامشخص',
        };

        $type = match (true) {
            preg_match('/iPad|Tablet/i', $ua) === 1 => 'تبلت',
            preg_match('/Mobile|Android|iPhone/i', $ua) === 1 => 'موبایل',
            default => 'رایانه',
        };

        return [
            'platform' => $platform,
            'browser' => $browser,
            'type' => $type,
            'label' => $browser.' روی '.$platform.' ('.$type.')',
            // هش پایدار نسبت به به‌روزرسانی نسخهٔ مرورگر
            'hash' => sha1($platform.'|'.$browser.'|'.$type),
        ];
    }
}
