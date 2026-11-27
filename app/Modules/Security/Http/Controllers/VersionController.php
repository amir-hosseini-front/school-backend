<?php

namespace App\Modules\Security\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Security\Support\SecLog;
use App\Modules\Security\Support\Tenant;
use App\Support\Audit\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * نسخه‌های قبلی رکوردها: تاریخچهٔ تغییرات (audit_logs) دانش‌آموز، کارمند و ولی را نشان می‌دهد
 * و هر ویرایش را برمی‌گرداند یا رکورد حذف‌شده را (بدون وابستگی‌های زنجیره‌ای) دوباره می‌سازد.
 */
class VersionController extends Controller
{
    private function cfg(string $type): array
    {
        $c = config('security.versioned_models.'.$type);
        abort_unless($c && class_exists($c['class']), 422, 'نوع رکورد نامعتبر است.');

        return $c;
    }

    private function protected(): array
    {
        return (array) config('security.version_protected');
    }

    public function types(): JsonResponse
    {
        return response()->json(['data' => collect(config('security.versioned_models'))->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label']])->values()]);
    }

    public function search(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'string'], 'q' => ['required', 'string', 'min:2', 'max:60']]);
        $class = $this->cfg($d['type'])['class'];
        $q = $d['q'];

        $rows = $class::query()->where(fn ($w) => $w->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%")->orWhere('mobile', 'like', "%$q%")->orWhere('national_id', 'like', "%$q%"))
            ->orderBy('last_name')->limit(20)->get(['id', 'first_name', 'last_name', 'mobile']);

        return response()->json(['data' => $rows->map(fn ($r) => ['id' => $r->id, 'name' => trim($r->first_name.' '.$r->last_name), 'mobile' => $r->mobile])]);
    }

    public function history(Request $request): JsonResponse
    {
        $d = $request->validate(['type' => ['required', 'string'], 'id' => ['required', 'integer']]);
        $class = $this->cfg($d['type'])['class'];

        $record = $class::query()->find($d['id']);
        $logs = Tenant::scope(AuditLog::query())->where('auditable_type', $class)->where('auditable_id', $d['id'])->orderByDesc('id')->limit(100)->get();
        $names = User::query()->whereIn('id', $logs->pluck('user_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id');
        $skip = $this->protected();

        $rows = $logs->map(function (AuditLog $l) use ($record, $names, $skip) {
            $old = Arr::except((array) ($l->diff['old'] ?? []), $skip);
            $new = Arr::except((array) ($l->diff['new'] ?? []), $skip);
            $changes = [];
            foreach (array_keys($l->event === 'deleted' ? $old : $new) as $f) {
                $changes[] = ['field' => $f, 'old' => $old[$f] ?? null, 'new' => $new[$f] ?? null, 'current' => $record ? $record->getAttribute($f) : null];
            }

            return [
                'id' => $l->id, 'event' => $l->event, 'user_name' => $names[$l->user_id] ?? null, 'created_at' => $l->created_at,
                'changes' => $changes,
                'revertable' => ($l->event === 'updated' && $record && $old) || ($l->event === 'deleted' && ! $record),
            ];
        });

        return response()->json(['exists' => (bool) $record, 'data' => $rows->values()]);
    }

    public function revert(Request $request, int $logId): JsonResponse
    {
        $log = AuditLog::query()->findOrFail($logId);
        abort_if(Tenant::id() && (int) $log->school_id !== Tenant::id(), 404);
        $type = collect(config('security.versioned_models'))->search(fn ($c) => $c['class'] === $log->auditable_type);
        abort_unless($type !== false, 422, 'این نوع رکورد قابل بازگردانی نیست.');
        $class = $log->auditable_type;
        $old = Arr::except((array) ($log->diff['old'] ?? []), $this->protected());

        if ($log->event === 'updated') {
            $m = $class::query()->find($log->auditable_id);
            abort_unless($m, 404, 'رکورد حذف شده است؛ ابتدا نسخهٔ «حذف» را بازیابی کنید.');
            abort_unless($old, 422, 'چیزی برای بازگردانی نیست.');
            $m->forceFill($old);
            abort_unless($m->isDirty(), 422, 'مقدارها همین‌حالا هم برابر آن نسخه است.');
            $m->save(); // Auditable خودش این بازگردانی را هم در تاریخچه ثبت می‌کند
            SecLog::event('record.reverted', 'warning', ['type' => $type, 'log' => $log->id, 'fields' => array_keys($old)], null, $log->school_id, $type, $log->auditable_id);

            return response()->json(['message' => 'مقدارهای آن ویرایش بازگردانده شد.']);
        }

        if ($log->event === 'deleted') {
            abort_if($class::query()->whereKey($log->auditable_id)->exists(), 422, 'این رکورد وجود دارد.');
            abort_unless($old, 422, 'اطلاعات رکورد حذف‌شده در تاریخچه موجود نیست.');
            try {
                $m = new $class;
                $m->forceFill($old);
                $m->forceFill(['id' => $log->auditable_id, 'school_id' => $log->school_id]);
                $m->save();
            } catch (QueryException $e) {
                abort(422, 'بازیابی ممکن نشد (احتمالاً کد یا شمارهٔ یکتای آن اکنون برای رکورد دیگری استفاده شده): '.mb_substr($e->getMessage(), 0, 120));
            }
            SecLog::event('record.restored', 'warning', ['type' => $type, 'log' => $log->id], null, $log->school_id, $type, $log->auditable_id);

            return response()->json(['message' => 'رکورد دوباره ساخته شد. وابستگی‌های آن (کلاس‌ها، حضور، نمرات و ...) که همراه حذف پاک شده‌اند بازنمی‌گردند؛ در صورت نیاز از پشتیبان کمک بگیرید.']);
        }

        abort(422, 'این رویداد قابل بازگردانی نیست.');
    }
}
