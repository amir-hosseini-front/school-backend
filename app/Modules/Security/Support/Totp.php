<?php

namespace App\Modules\Security\Support;

/** رمز یک‌بارمصرف مبتنی بر زمان (TOTP، RFC 6238) سازگار با Google Authenticator و اپ‌های مشابه */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secret(int $bytes = 20): string
    {
        return self::base32(random_bytes($bytes));
    }

    public static function base32(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function unbase32(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($s, '='))) as $ch) {
            $v = strpos(self::ALPHABET, $ch);
            if ($v !== false) {
                $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
            }
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }

    public static function code(string $secret, int $step, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $step), self::unbase32($secret), true);
        $off = ord($hash[19]) & 0xf;
        $val = ((ord($hash[$off]) & 0x7f) << 24) | ((ord($hash[$off + 1]) & 0xff) << 16) | ((ord($hash[$off + 2]) & 0xff) << 8) | (ord($hash[$off + 3]) & 0xff);

        return str_pad((string) ($val % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** شمارندهٔ زمانی که کد با آن می‌خواند (با ±۱ پنجره) یا null */
    public static function match(string $secret, string $code, ?int $now = null, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', strtr($code, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
        if (! is_string($code) || ! ctype_digit($code) || strlen($code) !== 6) {
            return null;
        }
        $step = intdiv($now ?? time(), 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::code($secret, $step + $i), $code)) {
                return $step + $i;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    /** کدهای بازیابی: متن ساده برای نمایش یک‌بار + هش برای ذخیره */
    public static function recoveryCodes(int $n = 8): array
    {
        $plain = [];
        for ($i = 0; $i < $n; $i++) {
            $plain[] = strtolower(bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(2)));
        }

        return ['plain' => $plain, 'hashed' => array_map([self::class, 'hashRecovery'], $plain)];
    }

    public static function hashRecovery(string $code): string
    {
        return hash_hmac('sha256', strtolower(trim($code)), (string) config('app.key'));
    }
}
