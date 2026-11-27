<?php

namespace App\Modules\Workflow\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/** امضای الکترونیکی ساده: تأیید با گذرواژه + مهر HMAC روی محتوا (ضد دست‌کاری). این امضا «گواهی دیجیتال» نیست. */
final class Signature
{
    public static function confirm(User $user, ?string $password): void
    {
        abort_unless($password && Hash::check($password, $user->password), 422, 'برای امضا، گذرواژهٔ خودتان را درست وارد کنید.');
    }

    public static function make(string ...$parts): string
    {
        return hash_hmac('sha256', implode('|', $parts), (string) config('app.key'));
    }
}
