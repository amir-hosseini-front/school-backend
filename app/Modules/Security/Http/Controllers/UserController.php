<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Models\UserSecurity;
use App\Modules\Security\Support\AccessScope;
use App\Modules\Security\Support\Catalog;
use App\Modules\Security\Support\Lockout;
use App\Modules\Security\Support\PasswordPolicy;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** مدیریت حساب‌ها: نقش‌ها، قفل، رمز موقت، نشست‌ها، دومرحله‌ای، محدودیت کلاس/درس */
class UserController extends Controller
{
    private function target(int $id): User
    {
        return Tenant::scope(User::query())->findOrFail($id);
    }

    /** کاربر فقط روی حساب‌هایی عمل می‌کند که همهٔ نقش‌هایشان را خودش می‌تواند بدهد (جلوگیری از ارتقای دسترسی) */
    private function authorizeTarget(Request $request, User $target): void
    {
        abort_if($target->id === $request->user()->id, 422, 'این کار را برای حساب خودتان از «امنیت حساب من» انجام دهید.');
        if (Tenant::isSystem($request->user())) {
            return;
        }
        abort_if($target->school_id !== $request->user()->school_id, 404);
        $assignable = Catalog::assignableRoles($request->user(), $target->school_id);
        abort_if(array_diff($target->getRoleNames()->all(), $assignable), 403, 'این حساب نقشی دارد که شما اجازهٔ مدیریتش را ندارید.');
    }

    private function labels(?int $sid): array
    {
        $out = [];
        foreach (Catalog::systemRoles() as $n) {
            $out[$n] = Catalog::systemLabel($n);
        }
        $custom = DB::table('security_roles as s')->join('roles as r', 'r.id', '=', 's.role_id')->when($sid, fn ($q) => $q->where('s.school_id', $sid))->get(['r.name', 's.label']);
        foreach ($custom as $c) {
            $out[$c->name] = $c->label;
        }

        return $out;
    }

    public function index(Request $request): JsonResponse
    {
        $sid = Tenant::id();
        $q = Tenant::scope(User::query()->with('roles:id,name'), 'users.school_id');
        if ($s = trim((string) $request->input('search', ''))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('username', 'like', "%$s%")->orWhere('mobile', 'like', "%$s%"));
        }
        if ($role = $request->input('role')) {
            $q->whereHas('roles', fn ($r) => $r->where('name', $role));
        }
        $page = $q->orderBy('name')->paginate(min(100, max(5, (int) $request->input('per_page', 25))));
        $ids = $page->getCollection()->pluck('id')->all() ?: [0];

        $sec = UserSecurity::query()->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $last = DB::table('security_login_logs')->whereIn('user_id', $ids)->where('status', 'success')->groupBy('user_id')->selectRaw('user_id, MAX(created_at) as m')->pluck('m', 'user_id');
        $sess = DB::table('security_sessions as s')->join('personal_access_tokens as t', 't.id', '=', 's.token_id')->whereIn('s.user_id', $ids)->whereNull('s.ended_at')
            ->groupBy('s.user_id')->selectRaw('s.user_id, COUNT(*) as c')->pluck('c', 'user_id');

        $page->getCollection()->transform(function (User $u) use ($sec, $last, $sess) {
            $s = $sec[$u->id] ?? null;

            return [
                'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'mobile' => $u->mobile, 'school_id' => $u->school_id,
                'is_active' => (bool) $u->is_active, 'roles' => $u->roles->pluck('name')->values(),
                'two_factor' => (bool) ($s && $s->twoFactorEnabled()), 'must_change_password' => (bool) ($s && $s->must_change_password),
                'locked' => Lockout::isLocked($u->username, $u->mobile), 'last_login' => $last[$u->id] ?? null, 'sessions' => (int) ($sess[$u->id] ?? 0),
            ];
        });

        $assignable = Catalog::assignableRoles($request->user(), $sid);
        $labels = $this->labels($sid);

        return response()->json($page->toArray() + [
            'role_labels' => $labels,
            'assignable_roles' => array_map(fn ($n) => ['name' => $n, 'label' => $labels[$n] ?? $n], $assignable),
        ]);
    }

    public function updateRoles(Request $request, int $id): JsonResponse
    {
        $target = $this->target($id);
        abort_if($target->id === $request->user()->id, 422, 'نقش‌های حساب خودتان را نمی‌توانید تغییر دهید.');
        $new = (array) $request->validate(['roles' => ['present', 'array'], 'roles.*' => ['string', 'max:100']])['roles'];

        $assignable = Catalog::assignableRoles($request->user(), $target->school_id);
        $current = $target->getRoleNames()->all();
        $locked = array_diff($current, $assignable); // نقش‌هایی که این کاربر نمی‌تواند بدهد/بگیرد
        abort_if(array_diff($new, $assignable, $locked), 403, 'اجازهٔ دادن یکی از این نقش‌ها را ندارید.');
        $final = array_values(array_unique(array_merge(array_intersect($new, $assignable), $locked)));

        if (in_array('admin', $current, true) && ! in_array('admin', $final, true) && $target->school_id) {
            $others = User::role('admin')->where('school_id', $target->school_id)->where('id', '<>', $target->id)->count();
            abort_if($others === 0, 422, 'هر مدرسه باید دست‌کم یک مدیر داشته باشد.');
        }

        $target->syncRoles($final);
        Catalog::forgetCache();
        SecLog::event('user.roles_changed', 'warning', ['from' => $current, 'to' => $final], null, $target->school_id, 'user', $target->id);

        return response()->json(['roles' => $final]);
    }

    public function unlock(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        $this->authorizeTarget($request, $t);
        Lockout::unlock($t->username, $t->mobile);
        SecLog::event('user.unlocked', 'info', [], null, $t->school_id, 'user', $t->id);

        return response()->json(['message' => 'قفل حساب باز شد.']);
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        $this->authorizeTarget($request, $t);

        $temp = PasswordPolicy::temporary();
        DB::table('users')->where('id', $t->id)->update(['password' => Hash::make($temp), 'updated_at' => now()]);
        $sec = UserSecurity::forUser($t->id);
        $sec->must_change_password = true;
        $sec->save();
        Lockout::unlock($t->username, $t->mobile);
        SessionTracker::revokeUser($t->id, null, 'password');
        SecLog::event('user.password_reset', 'warning', [], null, $t->school_id, 'user', $t->id);

        return response()->json(['temporary_password' => $temp, 'message' => 'رمز موقت فقط همین یک بار نمایش داده می‌شود. کاربر در اولین ورود باید رمز را عوض کند.']);
    }

    public function revokeSessions(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        $this->authorizeTarget($request, $t);
        $n = SessionTracker::revokeUser($t->id, null, 'revoked');
        SecLog::event('user.sessions_revoked', 'warning', ['count' => $n], null, $t->school_id, 'user', $t->id);

        return response()->json(['closed' => $n]);
    }

    public function sessions(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        $rows = DB::table('security_sessions as s')->join('personal_access_tokens as t', 't.id', '=', 's.token_id')->where('s.user_id', $t->id)->whereNull('s.ended_at')
            ->orderByDesc('s.last_seen_at')->get(['s.id', 's.device', 's.ip', 's.created_at', 's.last_seen_at']);

        return response()->json(['data' => $rows]);
    }

    public function disableTwoFactor(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        $this->authorizeTarget($request, $t);
        UserSecurity::forUser($t->id)->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        DB::table('security_sessions')->where('user_id', $t->id)->whereNull('ended_at')->update(['two_factor_state' => 'n/a']);
        SecLog::event('2fa.reset_by_admin', 'warning', [], null, $t->school_id, 'user', $t->id);

        return response()->json(['message' => 'احراز هویت دومرحلهٔ این کاربر غیرفعال شد.']);
    }

    // ---------- محدودیت دسترسی ----------

    public function scopes(int $id): JsonResponse
    {
        $t = $this->target($id);
        $out = array_fill_keys(AccessScope::TYPES, []);
        foreach (DB::table('security_access_scopes')->where('user_id', $t->id)->get(['scope_type', 'scope_id']) as $r) {
            $out[$r->scope_type][] = (int) $r->scope_id;
        }

        return response()->json($out);
    }

    public function updateScopes(Request $request, int $id): JsonResponse
    {
        $t = $this->target($id);
        abort_unless($t->school_id, 422, 'برای کاربران سطح سامانه محدودیت کلاس تعریف نمی‌شود.');
        $rules = [];
        foreach (AccessScope::TYPES as $type) {
            $rules[$type] = ['nullable', 'array'];
            $rules[$type.'.*'] = ['integer', 'min:1'];
        }
        $data = $request->validate($rules);

        DB::transaction(function () use ($t, $data, $request) {
            DB::table('security_access_scopes')->where('user_id', $t->id)->delete();
            $rows = [];
            foreach (AccessScope::TYPES as $type) {
                foreach (array_unique($data[$type] ?? []) as $sid) {
                    $rows[] = ['school_id' => $t->school_id, 'user_id' => $t->id, 'scope_type' => $type, 'scope_id' => (int) $sid, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            if ($rows) {
                DB::table('security_access_scopes')->insert($rows);
            }
        });
        AccessScope::forget();
        SecLog::event('user.scopes_changed', 'info', array_map(fn ($t2) => count($data[$t2] ?? []), array_combine(AccessScope::TYPES, AccessScope::TYPES)), null, $t->school_id, 'user', $t->id);

        return response()->json(['message' => 'ذخیره شد.']);
    }
}
