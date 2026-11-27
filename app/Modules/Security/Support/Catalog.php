<?php

namespace App\Modules\Security\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** فهرست نقش‌ها و مجوزها (نقش‌های سیستمی از module.php ماژول‌ها + نقش‌های سفارشی هر مدرسه) */
final class Catalog
{
    public static function guard(): string
    {
        static $guard = null;

        return $guard ??= (string) (Role::query()->where('name', 'admin')->value('guard_name') ?? config('auth.defaults.guard', 'web'));
    }

    public static function forgetCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return string[] */
    public static function allPermissions(): array
    {
        return Permission::query()->where('guard_name', self::guard())->orderBy('name')->pluck('name')->all();
    }

    /** نقش‌های پیش‌فرض هر ماژول فعال: نقش => فهرست مجوز. '*' فقط به‌معنی همهٔ مجوزهای همان ماژول است (مثل PermissionSeeder) */
    public static function defaults(): array
    {
        $out = [];
        foreach (\App\Providers\ModuleServiceProvider::manifests() as $manifest) {
            $own = (array) ($manifest['permissions'] ?? []);
            foreach ((array) ($manifest['roles'] ?? []) as $role => $perms) {
                $perms = $perms === ['*'] ? $own : (array) $perms;
                $out[$role] = array_values(array_unique(array_merge($out[$role] ?? [], $perms)));
            }
        }

        return $out;
    }

    /** نام نقش‌های سیستمی (مشترک بین همهٔ مدرسه‌ها) */
    public static function systemRoles(): array
    {
        return array_values(array_unique(array_merge(array_keys(config('security.labels.roles')), array_keys(self::defaults()))));
    }

    public static function isSystemRole(string $name): bool
    {
        return in_array($name, self::systemRoles(), true);
    }

    public static function defaultPermissionsFor(string $role): array
    {
        return array_values(array_intersect(self::defaults()[$role] ?? [], self::allPermissions()));
    }

    public static function systemLabel(string $name): string
    {
        return config('security.labels.roles.'.$name, $name);
    }

    /** مجوزهای گروه‌بندی‌شده برای ماتریس دسترسی؛ can_grant = کاربر جاری می‌تواند آن را به دیگری بدهد */
    public static function groups(User $actor): array
    {
        $labels = config('security.labels');
        $isSystem = Tenant::isSystem($actor);
        $held = $isSystem ? null : array_flip($actor->getAllPermissions()->pluck('name')->all());
        $groups = [];

        foreach (self::allPermissions() as $name) {
            [$mod, $act] = array_pad(explode('.', $name, 2), 2, '');
            $groups[$mod] ??= ['key' => $mod, 'label' => $labels['modules'][$mod] ?? $mod, 'items' => []];
            $groups[$mod]['items'][] = [
                'name' => $name,
                'label' => $labels['actions'][$act] ?? $act,
                'can_grant' => $isSystem || isset($held[$name]),
            ];
        }

        return array_values($groups);
    }

    /** نام نقش‌هایی که کاربر می‌تواند به دیگران بدهد: مجوزهای نقش ⊆ مجوزهای خودش */
    public static function assignableRoles(User $actor, ?int $schoolId): array
    {
        $isSystem = Tenant::isSystem($actor);
        $held = $isSystem ? null : $actor->getAllPermissions()->pluck('name')->all();
        $customIds = $schoolId ? DB::table('security_roles')->where('school_id', $schoolId)->pluck('role_id')->all() : [];
        $roles = Role::query()->where('guard_name', self::guard())->with('permissions:id,name')->get()
            ->filter(fn (Role $r) => self::isSystemRole($r->name) || in_array($r->id, $customIds, true));

        $out = [];
        foreach ($roles as $r) {
            if (preg_match('/^(super|system)/i', $r->name) && ! $isSystem) {
                continue;
            }
            if ($held !== null && array_diff($r->permissions->pluck('name')->all(), $held)) {
                continue;
            }
            $out[] = $r->name;
        }

        return $out;
    }
}
