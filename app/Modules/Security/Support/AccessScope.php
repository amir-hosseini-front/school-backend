<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * محدودیت دسترسی بر اساس کلاس / درس / پایه.
 * اگر برای کاربر و نوع مورد نظر هیچ محدودیتی تعریف نشده باشد، بدون محدودیت است (null).
 *
 * نمونهٔ استفاده در یک کنترلر:
 *   $q = AccessScope::restrict(Student::query(), $request->user(), 'classroom', 'current_classroom_id');
 *   abort_unless(AccessScope::allows($request->user(), 'classroom', $classroomId), 403);
 */
final class AccessScope
{
    public const TYPES = ['classroom', 'subject', 'grade'];

    private static array $memo = [];

    /** @return int[]|null null = بدون محدودیت */
    public static function ids(User $user, string $type): ?array
    {
        if (! isset(self::$memo[$user->id])) {
            $all = array_fill_keys(self::TYPES, []);
            foreach (DB::table('security_access_scopes')->where('user_id', $user->id)->get(['scope_type', 'scope_id']) as $r) {
                $all[$r->scope_type][] = (int) $r->scope_id;
            }
            self::$memo[$user->id] = array_map(fn ($ids) => $ids ?: null, $all);
        }

        return self::$memo[$user->id][$type] ?? null;
    }

    public static function restrict($query, User $user, string $type, string $column)
    {
        $ids = self::ids($user, $type);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    public static function allows(User $user, string $type, int $id): bool
    {
        $ids = self::ids($user, $type);

        return $ids === null || in_array($id, $ids, true);
    }

    public static function forget(): void
    {
        self::$memo = [];
    }
}
