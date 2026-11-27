<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Security\Support\Catalog;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Settings;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** سیاست‌های امنیتی: رمز، قفل، دومرحله‌ای، نشست، هشدار، دانلود، پرونده محرمانه، نگهداری داده، دسترسی مدیر سامانه */
class SettingsController extends Controller
{
    private function canGlobal(Request $request): bool
    {
        return Tenant::isSystem($request->user()) || DB::table('schools')->count() <= 1;
    }

    public function show(Request $request): JsonResponse
    {
        $labels = config('security.labels.roles');
        $roles = array_map(fn ($n) => ['name' => $n, 'label' => $labels[$n] ?? $n], Catalog::systemRoles());

        return response()->json([
            'settings' => Settings::for(Tenant::id()),
            'can_edit_global' => $this->canGlobal($request),
            'scope' => Tenant::id() ? 'school' : 'global',
            'roles' => $roles,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $b = 'boolean';
        $data = $request->validate([
            'password.min_length' => ['integer', 'min:6', 'max:64'], 'password.require_mixed' => [$b], 'password.require_number' => [$b], 'password.max_age_days' => ['integer', 'min:0', 'max:3650'],
            'two_factor.required_roles' => ['array'], 'two_factor.required_roles.*' => ['string', 'max:100'],
            'session.idle_timeout_minutes' => ['integer', 'min:0', 'max:1440'], 'session.max_sessions' => ['integer', 'min:0', 'max:50'], 'session.token_lifetime_days' => ['integer', 'min:0', 'max:365'],
            'alerts.suspicious_login' => [$b], 'alerts.notify_admins' => [$b],
            'downloads.restrict' => [$b], 'downloads.max_per_hour' => ['integer', 'min:1', 'max:100000'], 'downloads.max_per_day' => ['integer', 'min:1', 'max:1000000'], 'downloads.log' => [$b],
            'confidential.enforce' => [$b], 'confidential.log_views' => [$b],
            'system_access.mode' => ['in:allowed,grant_required'],
            'retention.login_logs_days' => ['integer', 'min:30', 'max:3650'], 'retention.events_days' => ['integer', 'min:30', 'max:3650'],
            'retention.report_runs_days' => ['integer', 'min:30', 'max:3650'], 'retention.sessions_days' => ['integer', 'min:7', 'max:3650'],
            'lockout.max_attempts' => ['integer', 'min:3', 'max:20'], 'lockout.window_minutes' => ['integer', 'min:1', 'max:120'],
            'lockout.lock_minutes' => ['integer', 'min:1', 'max:1440'], 'lockout.ip_max_attempts' => ['integer', 'min:0', 'max:1000'],
            'recovery.enabled' => [$b], 'recovery.code_minutes' => ['integer', 'min:5', 'max:60'],
            'backup.auto' => [$b], 'backup.hour' => ['integer', 'min:0', 'max:23'], 'backup.keep' => ['integer', 'min:1', 'max:90'],
        ]);

        $globalPart = array_intersect_key($data, array_flip(Settings::GLOBAL_ONLY));
        $schoolPart = array_diff_key($data, $globalPart);
        $sid = Tenant::id();

        if ($globalPart) {
            abort_unless($this->canGlobal($request), 403, 'تنظیمات قفل ورود و پشتیبان‌گیری فقط توسط مدیر کل سامانه (یا در نصب تک‌مدرسه‌ای) قابل تغییر است.');
            Settings::save(null, $globalPart);
        }
        if ($schoolPart) {
            Settings::save($sid, $schoolPart); // بدون مدرسه (مدیر کل) = پیش‌فرض همهٔ مدرسه‌ها
        }
        SecLog::event('settings.updated', 'warning', ['keys' => array_keys($data)], null, $sid);

        return response()->json(['settings' => Settings::for($sid)]);
    }
}
