<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Support\Catalog;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * نقش‌ها و مجوزها.
 * - نقش‌های سیستمی (مدیر، معاون، معلم، ...) بین همهٔ مدرسه‌ها مشترک‌اند؛ فقط مدیر کل سامانه مجوزهای آن‌ها را عوض می‌کند.
 * - مدیر هر مدرسه نقش سفارشی مخصوص مدرسهٔ خودش می‌سازد (نام فنی c{مدرسه}_xxxx) و هیچ مجوزی را که خودش ندارد نمی‌تواند بدهد.
 */
class RoleController extends Controller
{
    private function table(): string
    {
        return (string) config('permission.table_names.model_has_roles', 'model_has_roles');
    }

    private function userCounts(?int $sid): array
    {
        return DB::table($this->table().' as m')->join('users as u', 'u.id', '=', 'm.model_id')
            ->where('m.model_type', (new User)->getMorphClass())->when($sid, fn ($q) => $q->where('u.school_id', $sid))
            ->groupBy('m.role_id')->selectRaw('m.role_id, COUNT(*) as c')->pluck('c', 'role_id')->all();
    }

    /** نقش قابل‌مشاهده برای کاربر جاری (سیستمی، یا سفارشی همین مدرسه) */
    private function visible(int $id): array
    {
        $role = Role::query()->where('guard_name', Catalog::guard())->with('permissions:id,name')->findOrFail($id);
        $isSystem = Catalog::isSystemRole($role->name);
        $meta = DB::table('security_roles')->where('role_id', $role->id)->first();
        abort_if(! $isSystem && (! $meta || (Tenant::id() && (int) $meta->school_id !== Tenant::id())), 404);

        return [$role, $isSystem, $meta];
    }

    private function grantable(Request $request, array $new, array $old = []): void
    {
        $actor = $request->user();
        if (Tenant::isSystem($actor)) {
            return;
        }
        $held = $actor->getAllPermissions()->pluck('name')->all();
        $bad = array_diff($new, $old, $held);
        abort_if($bad, 403, 'مجوزی را که خودتان ندارید نمی‌توانید بدهید: '.implode('، ', array_slice($bad, 0, 5)));
    }

    private function cleanPerms(array $names): array
    {
        return array_values(array_intersect(array_unique($names), Catalog::allPermissions()));
    }

    public function index(Request $request): JsonResponse
    {
        $sid = Tenant::id();
        $meta = DB::table('security_roles')->when($sid, fn ($q) => $q->where('school_id', $sid))->get()->keyBy('role_id');
        $counts = $this->userCounts($sid);
        $isSystemActor = Tenant::isSystem($request->user());

        $rows = [];
        foreach (Role::query()->where('guard_name', Catalog::guard())->withCount('permissions')->orderBy('id')->get() as $r) {
            $isSystem = Catalog::isSystemRole($r->name);
            $m = $meta[$r->id] ?? null;
            if (! $isSystem && ! $m) {
                continue;
            }
            $rows[] = [
                'id' => $r->id, 'name' => $r->name, 'is_system' => $isSystem,
                'label' => $isSystem ? Catalog::systemLabel($r->name) : $m->label,
                'description' => $m->description ?? null, 'permissions_count' => (int) $r->permissions_count,
                'users_count' => (int) ($counts[$r->id] ?? 0),
                'editable' => $isSystem ? ($isSystemActor && $r->name !== 'admin') : true,
            ];
        }

        return response()->json(['data' => $rows, 'can_edit_system' => $isSystemActor]);
    }

    public function permissions(Request $request): JsonResponse
    {
        return response()->json(['data' => Catalog::groups($request->user())]);
    }

    public function show(int $id): JsonResponse
    {
        [$role, $isSystem, $meta] = $this->visible($id);

        return response()->json([
            'id' => $role->id, 'name' => $role->name, 'is_system' => $isSystem,
            'label' => $isSystem ? Catalog::systemLabel($role->name) : $meta->label,
            'description' => $meta->description ?? null, 'permissions' => $role->permissions->pluck('name')->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $sid = Tenant::requireId();
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'],
            'permissions' => ['nullable', 'array'], 'permissions.*' => ['string', 'max:100'], 'copy_from' => ['nullable', 'integer'],
        ]);
        abort_if(DB::table('security_roles')->where('school_id', $sid)->where('label', $data['label'])->exists(), 422, 'نقشی با این نام وجود دارد.');

        $perms = $this->cleanPerms($data['permissions'] ?? []);
        $based = null;
        if (! empty($data['copy_from'])) {
            [$src] = $this->visible((int) $data['copy_from']);
            $perms = $this->cleanPerms($src->permissions->pluck('name')->all());
            $based = $src->name;
        }
        $this->grantable($request, $perms);

        $role = Role::create(['name' => 'c'.$sid.'_'.Str::lower(Str::random(8)), 'guard_name' => Catalog::guard()]);
        $role->syncPermissions($perms);
        DB::table('security_roles')->insert([
            'school_id' => $sid, 'role_id' => $role->id, 'label' => $data['label'], 'description' => $data['description'] ?? null,
            'based_on' => $based, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Catalog::forgetCache();
        SecLog::event('role.created', 'info', ['label' => $data['label'], 'permissions' => count($perms)], null, $sid, 'role', $role->id);

        return response()->json(['id' => $role->id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        [$role, $isSystem, $meta] = $this->visible($id);
        $actor = $request->user();
        abort_if($role->name === 'admin', 422, 'مجوزهای نقش «مدیر» تغییر نمی‌کند.');
        abort_if($isSystem && ! Tenant::isSystem($actor), 403, 'نقش‌های سیستمی بین همهٔ مدرسه‌ها مشترک است و فقط مدیر کل سامانه می‌تواند آن را تغییر دهد. از آن یک نقش سفارشی بسازید.');

        $data = $request->validate([
            'label' => [$isSystem ? 'nullable' : 'required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'],
            'permissions' => ['present', 'array'], 'permissions.*' => ['string', 'max:100'],
        ]);

        $old = $role->permissions->pluck('name')->all();
        $new = $this->cleanPerms($data['permissions']);
        $this->grantable($request, $new, $old);

        if (! $isSystem) {
            abort_if(DB::table('security_roles')->where('school_id', $meta->school_id)->where('label', $data['label'])->where('role_id', '<>', $role->id)->exists(), 422, 'نقشی با این نام وجود دارد.');
            DB::table('security_roles')->where('role_id', $role->id)->update(['label' => $data['label'], 'description' => $data['description'] ?? null, 'updated_at' => now()]);
        }
        $role->syncPermissions($new);
        Catalog::forgetCache();
        SecLog::event('role.updated', $isSystem ? 'warning' : 'info', ['role' => $role->name, 'added' => array_values(array_diff($new, $old)), 'removed' => array_values(array_diff($old, $new))], null, $meta->school_id ?? null, 'role', $role->id);

        return response()->json(['id' => $role->id]);
    }

    public function destroy(int $id): JsonResponse
    {
        [$role, $isSystem, $meta] = $this->visible($id);
        abort_if($isSystem, 422, 'نقش‌های سیستمی حذف نمی‌شوند.');
        abort_if(DB::table($this->table())->where('role_id', $role->id)->exists(), 422, 'این نقش به کاربرانی داده شده است؛ ابتدا آن‌ها را به نقش دیگری منتقل کنید.');

        DB::table('security_roles')->where('role_id', $role->id)->delete();
        $role->delete();
        Catalog::forgetCache();
        SecLog::event('role.deleted', 'warning', ['label' => $meta->label], null, (int) $meta->school_id, 'role', $id);

        return response()->json(null, 204);
    }

    /** بازگردانی مجوزهای یک نقش سیستمی به پیش‌فرض ماژول‌ها */
    public function reset(Request $request, int $id): JsonResponse
    {
        [$role, $isSystem] = $this->visible($id);
        abort_unless($isSystem && Tenant::isSystem($request->user()), 403, 'فقط مدیر کل سامانه می‌تواند نقش سیستمی را بازنشانی کند.');
        abort_if($role->name === 'admin', 422, 'نقش «مدیر» همیشه همهٔ مجوزها را دارد.');

        $role->syncPermissions(Catalog::defaultPermissionsFor($role->name));
        Catalog::forgetCache();
        SecLog::event('role.reset', 'warning', ['role' => $role->name], null, null, 'role', $role->id);

        return response()->json(['permissions' => $role->fresh('permissions')->permissions->pluck('name')->values()]);
    }
}
