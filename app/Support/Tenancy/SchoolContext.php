<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\Auth;

class SchoolContext
{
    /** مدرسهٔ اجباری برای اجرای بدون کاربر (فرمان‌های زمان‌بندی‌شده) */
    private static ?int $override = null;

    public static function runAs(int $schoolId, callable $callback): mixed
    {
        $previous = self::$override;
        self::$override = $schoolId;

        try {
            return $callback();
        } finally {
            self::$override = $previous;
        }
    }

    /**
     * مدرسه فعال درخواست جاری.
     * - کاربران مدرسه: همیشه مدرسه خودشان.
     * - مدیر کل (بدون مدرسه): از هدر X-School-Id، در غیر این صورت null (همه مدارس).
     */
    public static function id(): ?int
    {
        if (self::$override) {
            return self::$override;
        }

        $user = Auth::user();
        if (! $user) {
            return null;
        }

        if ($user->school_id) {
            return (int) $user->school_id;
        }

        $header = request()->header('X-School-Id');

        return $header ? (int) $header : null;
    }
}
