<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** سوابق ورود، رویدادهای امنیتی و فعالیت کاربران */
class LogController extends Controller
{
    private function dates($q, Request $request, string $col): void
    {
        if ($f = $request->input('from')) {
            $q->whereDate($col, '>=', $f);
        }
        if ($t = $request->input('to')) {
            $q->whereDate($col, '<=', $t);
        }
    }

    public function logins(Request $request): JsonResponse
    {
        $q = Tenant::scope(DB::table('security_login_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id'), 'l.school_id');
        if ($s = $request->input('status')) {
            $q->where('l.status', $s);
        }
        if ($s = trim((string) $request->input('q', ''))) {
            $q->where(fn ($w) => $w->where('l.identifier', 'like', "%$s%")->orWhere('l.ip', 'like', "%$s%")->orWhere('u.name', 'like', "%$s%"));
        }
        $this->dates($q, $request, 'l.created_at');

        return response()->json($q->orderByDesc('l.id')->select('l.id', 'l.status', 'l.reason', 'l.identifier', 'l.ip', 'l.device', 'l.created_at', 'u.name as user_name')->paginate(50));
    }

    public function events(Request $request): JsonResponse
    {
        $q = Tenant::scope(DB::table('security_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id'), 'e.school_id');
        if ($s = $request->input('severity')) {
            $q->where('e.severity', $s);
        }
        if ($s = trim((string) $request->input('event', ''))) {
            $q->where('e.event', 'like', $s.'%');
        }
        $this->dates($q, $request, 'e.created_at');
        $page = $q->orderByDesc('e.id')->select('e.id', 'e.event', 'e.severity', 'e.subject_type', 'e.subject_id', 'e.meta', 'e.ip', 'e.created_at', 'u.name as user_name')->paginate(50);
        $page->getCollection()->transform(function ($r) {
            $r->meta = $r->meta ? json_decode($r->meta, true) : null;

            return $r;
        });

        return response()->json($page);
    }

    /** فعالیت کاربران از جدول audit_logs (ستون‌ها هرچه باشد نمایش داده می‌شود) */
    public function activity(Request $request): JsonResponse
    {
        if (! Schema::hasTable('audit_logs')) {
            return response()->json(['data' => [], 'available' => false]);
        }
        $q = DB::table('audit_logs');
        if (Schema::hasColumn('audit_logs', 'school_id')) {
            Tenant::scope($q, 'school_id');
        } elseif (Tenant::id()) {
            return response()->json(['data' => [], 'available' => false]); // بدون ستون مدرسه نمی‌توان جداسازی کرد
        }
        if (($u = $request->input('user_id')) && Schema::hasColumn('audit_logs', 'user_id')) {
            $q->where('user_id', (int) $u);
        }
        $this->dates($q, $request, 'created_at');
        $page = $q->orderByDesc('id')->paginate(50);

        $names = Schema::hasColumn('audit_logs', 'user_id')
            ? DB::table('users')->whereIn('id', $page->getCollection()->pluck('user_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id') : collect();
        $page->getCollection()->transform(fn ($r) => (array) $r + ['user_name' => $names[$r->user_id ?? 0] ?? null]);

        return response()->json($page->toArray() + ['available' => true]);
    }
}
