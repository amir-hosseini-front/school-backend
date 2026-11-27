<?php

namespace App\Modules\Security\Support;

/** سیاست رمز عبور */
final class PasswordPolicy
{
    /** @return string[] پیام‌های نقض سیاست (خالی = معتبر) */
    public static function violations(string $password, array $policy, array $context = []): array
    {
        $errors = [];
        $min = max(6, (int) ($policy['min_length'] ?? 8));

        if (mb_strlen($password) < $min) {
            $errors[] = 'رمز عبور باید حداقل '.$min.' نویسه باشد.';
        }
        if (! empty($policy['require_number']) && ! preg_match('/[0-9۰-۹٠-٩]/u', $password)) {
            $errors[] = 'رمز عبور باید حداقل یک عدد داشته باشد.';
        }
        if (! empty($policy['require_mixed']) && (! preg_match('/[A-Z]/', $password) || ! preg_match('/[a-z]/', $password))) {
            $errors[] = 'رمز عبور باید شامل حروف بزرگ و کوچک انگلیسی باشد.';
        }
        if (in_array(mb_strtolower($password), (array) config('security.weak_passwords'), true)) {
            $errors[] = 'این رمز عبور بسیار رایج و ناامن است.';
        }
        foreach ($context as $c) {
            if ($c && mb_strtolower($password) === mb_strtolower((string) $c)) {
                $errors[] = 'رمز عبور نباید با نام کاربری یا شمارهٔ موبایل یکی باشد.';
                break;
            }
        }

        return $errors;
    }

    public static function validate(string $password, array $policy, array $context = []): void
    {
        $e = self::violations($password, $policy, $context);
        if ($e) {
            abort(422, implode(' ', $e));
        }
    }

    /** رمز موقت قابل‌خواندن (بدون نویسه‌های مبهم) */
    public static function temporary(int $length = 12): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $letters.$digits;
        $out = $letters[random_int(0, strlen($letters) - 1)].strtoupper($letters[random_int(0, strlen($letters) - 1)]).$digits[random_int(0, 7)].$digits[random_int(0, 7)];
        while (strlen($out) < $length) {
            $out .= $all[random_int(0, strlen($all) - 1)];
        }

        return str_shuffle($out);
    }
}
