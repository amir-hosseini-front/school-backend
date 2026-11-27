<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * پشتیبان کل پایگاه‌داده است و داده‌های همهٔ مدرسه‌ها را دربر دارد؛
 * پس فقط مدیر کل سامانه، یا مدیر مدرسه در نصب تک‌مدرسه‌ای، به آن دسترسی دارد.
 */
final class BackupAccess
{
    public static function allowed(?User $user): bool
    {
        if (! $user || ! $user->can('security.backup')) {
            return false;
        }
        if (Tenant::isSystem($user)) {
            return true;
        }

        return DB::table('schools')->count() <= 1;
    }
}
