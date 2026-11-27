<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use App\Support\Tenancy\SchoolContext;

/** جداسازی مدرسه‌ها: کاربر مدرسه‌ای همیشه به مدرسهٔ خودش محدود است؛ مدیر کل بدون هدر X-School-Id همه را می‌بیند. */
final class Tenant
{
    public static function id(): ?int
    {
        return SchoolContext::id();
    }

    public static function scope($query, string $column = 'school_id')
    {
        $sid = self::id();

        return $sid ? $query->where($column, $sid) : $query;
    }

    public static function requireId(): int
    {
        $sid = self::id();
        abort_unless($sid, 422, 'مدرسه مشخص نشده است.');

        return $sid;
    }

    /** مدیر کل سامانه = کاربر بدون مدرسه */
    public static function isSystem(?User $user): bool
    {
        return $user !== null && empty($user->school_id);
    }
}
