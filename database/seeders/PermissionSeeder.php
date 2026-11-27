<?php

namespace Database\Seeders;

use App\Providers\ModuleServiceProvider;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * نقش‌ها و مجوزها از module.php هر ماژول فعال خوانده می‌شوند؛
 * با افزودن ماژول جدید فقط کافی است این seeder دوباره اجرا شود.
 */
class PermissionSeeder extends Seeder
{
    public const BASE_ROLES = ['super-admin', 'admin', 'deputy', 'teacher', 'counselor', 'student', 'guardian', 'accountant'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::BASE_ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        $rolePermissions = [];

        foreach (ModuleServiceProvider::manifests() as $manifest) {
            $permissions = $manifest['permissions'] ?? [];

            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            foreach ($manifest['roles'] ?? [] as $role => $list) {
                $list = $list === ['*'] ? $permissions : $list;
                $rolePermissions[$role] = array_merge($rolePermissions[$role] ?? [], $list);
            }
        }

        foreach ($rolePermissions as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions(array_unique($permissions));
        }
    }
}
