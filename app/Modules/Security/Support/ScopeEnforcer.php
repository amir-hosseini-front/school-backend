<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * اعمال خودکار محدودیت کلاس/درس/پایه:
 *  - روی مدل‌های config('security.scoped_models') یک Global Scope برای کاربر جاری اضافه می‌شود؛
 *    پس فهرست، نمایش، ویرایش و حذف خارج از محدوده «پیدا نمی‌شود».
 *  - پارامترهای درخواست (classroom_id، subject_id ...) خارج از محدوده = ۴۰۳.
 */
final class ScopeEnforcer
{
    private static array $done = [];

    public static function apply(User $user): void
    {
        if (isset(self::$done[$user->id])) {
            return;
        }
        self::$done[$user->id] = true;

        foreach ((array) config('security.scoped_models') as $model => $cols) {
            if (! class_exists($model)) {
                continue;
            }
            foreach ($cols as $type => $col) {
                $ids = AccessScope::ids($user, $type);
                if ($ids === null) {
                    continue;
                }
                $model::addGlobalScope('security_'.$type, function (Builder $q) use ($col, $ids) {
                    $q->whereIn($q->getModel()->qualifyColumn($col), $ids);
                });
            }
        }
    }

    /** نام نوع محدودیتی که درخواست از آن عبور کرده (برای پیام)، یا null اگر مجاز است */
    public static function violation(Request $request, User $user): ?string
    {
        foreach ((array) config('security.scoped_params') as $type => $keys) {
            $ids = AccessScope::ids($user, $type);
            if ($ids === null) {
                continue;
            }
            foreach ($keys as $key) {
                $value = $request->input($key);
                foreach ((array) $value as $v) {
                    if (is_numeric($v) && ! in_array((int) $v, $ids, true)) {
                        return $type;
                    }
                }
            }
        }

        return null;
    }
}
