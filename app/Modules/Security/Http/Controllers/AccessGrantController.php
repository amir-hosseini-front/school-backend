<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Support\Notify;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * مجوزهای موقت:
 *  - support: ورود مدیر کل سامانه به داده‌های این مدرسه (وقتی «دسترسی مدیر سامانه» روی «فقط با مجوز» است)
 *  - confidential: دسترسی یک کاربر به پرونده‌های محرمانه (وقتی حالت اجباری فعال است)
 */
class AccessGrantController extends Controller
{
    // ---------- مدیر کل سامانه ----------

    public function support(): JsonResponse
    {
        $sid = Tenant::requireId();
        $rows = DB::table('security_support_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')->where('g.school_id', $sid)
            ->orderByDesc('g.id')->limit(100)->get(['g.id', 'g.reason', 'g.expires_at', 'g.revoked_at', 'g.created_at', 'u.name as user_name']);

        return response()->json([
            'data' => $rows,
            'system_users' => User::query()->whereNull('school_id')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeSupport(Request $request): JsonResponse
    {
        $sid = Tenant::requireId();
        $d = $request->validate(['user_id' => ['required', 'integer'], 'hours' => ['required', 'integer', 'min:1', 'max:168'], 'reason' => ['required', 'string', 'max:300']]);
        $u = User::query()->whereNull('school_id')->findOrFail($d['user_id']);

        $id = DB::table('security_support_grants')->insertGetId([
            'school_id' => $sid, 'user_id' => $u->id, 'reason' => $d['reason'], 'expires_at' => now()->addHours($d['hours']),
            'granted_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        SecLog::event('support.granted', 'warning', ['to' => $u->name, 'hours' => $d['hours']], null, $sid, 'user', $u->id);

        return response()->json(['id' => $id], 201);
    }

    public function revokeSupport(int $id): JsonResponse
    {
        $n = DB::table('security_support_grants')->where('id', $id)->where('school_id', Tenant::requireId())->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);
        SecLog::event('support.revoked', 'info', [], null, Tenant::id(), 'grant', $id);

        return response()->json(null, 204);
    }

    // ---------- پرونده‌های محرمانه ----------

    public function confidential(): JsonResponse
    {
        $sid = Tenant::requireId();
        $rows = DB::table('security_confidential_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')->where('g.school_id', $sid)
            ->orderByDesc('g.id')->limit(200)->get(['g.id', 'g.resource_type', 'g.resource_id', 'g.reason', 'g.expires_at', 'g.revoked_at', 'g.created_at', 'u.name as user_name']);

        return response()->json(['data' => $rows, 'types' => config('security.confidential_types')]);
    }

    public function storeConfidential(Request $request): JsonResponse
    {
        $sid = Tenant::requireId();
        $d = $request->validate([
            'user_id' => ['required', 'integer'], 'resource_type' => ['required', 'in:'.implode(',', array_keys(config('security.confidential_types')))],
            'resource_id' => ['nullable', 'integer', 'min:1'], 'hours' => ['required', 'integer', 'min:1', 'max:720'], 'reason' => ['required', 'string', 'max:300'],
        ]);
        $u = User::query()->where('school_id', $sid)->findOrFail($d['user_id']);

        $id = DB::table('security_confidential_grants')->insertGetId([
            'school_id' => $sid, 'user_id' => $u->id, 'resource_type' => $d['resource_type'], 'resource_id' => $d['resource_id'] ?? null,
            'reason' => $d['reason'], 'expires_at' => now()->addHours($d['hours']), 'granted_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        SecLog::event('confidential.granted', 'warning', ['to' => $u->name, 'type' => $d['resource_type'], 'resource' => $d['resource_id'] ?? null], null, $sid, $d['resource_type'], $d['resource_id'] ?? null);
        Notify::users($sid, [$u->id], 'مجوز دسترسی به پرونده محرمانه', 'برای شما مجوز موقت دسترسی به «'.config('security.confidential_types.'.$d['resource_type']).'» صادر شد.');

        return response()->json(['id' => $id], 201);
    }

    public function revokeConfidential(int $id): JsonResponse
    {
        $n = DB::table('security_confidential_grants')->where('id', $id)->where('school_id', Tenant::requireId())->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        abort_unless($n, 404);
        SecLog::event('confidential.revoked', 'info', [], null, Tenant::id(), 'grant', $id);

        return response()->json(null, 204);
    }

    /** ثبت مشاهده/ردشدن دسترسی به پرونده‌های محرمانه */
    public function confidentialLog(): JsonResponse
    {
        $q = Tenant::scope(DB::table('security_events as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id'), 'e.school_id')->where('e.event', 'like', 'confidential.%');
        $page = $q->orderByDesc('e.id')->select('e.id', 'e.event', 'e.severity', 'e.subject_type', 'e.subject_id', 'e.meta', 'e.created_at', 'u.name as user_name')->paginate(50);
        $page->getCollection()->transform(function ($r) {
            $r->meta = $r->meta ? json_decode($r->meta, true) : null;

            return $r;
        });

        return response()->json($page);
    }
}
