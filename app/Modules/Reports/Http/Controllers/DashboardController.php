<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Models\ReportKpi;
use App\Modules\Reports\Support\Metrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** داشبورد لحظه‌ای وضعیت مدرسه + شاخص‌های اختصاصی */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('reports.view') || $user->can('reports.finance'), 403);
        abort_unless(\App\Support\Tenancy\SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $snap = Metrics::snapshot($request->boolean('fresh') && $user->can('reports.manage'));
        $dash = $snap['dashboard'];
        $catalog = Metrics::catalog();

        $canAcademic = $user->can('reports.view');
        $canFinance = $user->can('reports.finance');

        if (! $canFinance) {
            unset($dash['finance']);
        }
        if (! $canAcademic) {
            $dash = array_intersect_key($dash, array_flip(['generated_at', 'finance']));
        }

        $kpis = ReportKpi::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map(function (ReportKpi $k) use ($snap, $catalog, $user) {
            $m = $catalog[$k->metric] ?? null;
            if (! $m || ! $user->can($m['permission'])) {
                return null;
            }
            $v = $snap['metrics'][$k->metric] ?? null;

            return [
                'id' => $k->id, 'name' => $k->name, 'description' => $k->description, 'unit' => $m['unit'], 'comparator' => $k->comparator,
                'target' => (float) $k->target, 'warn_threshold' => $k->warn_threshold !== null ? (float) $k->warn_threshold : null,
                'value' => $v !== null ? (float) $v : null, 'status' => Metrics::evaluate($k, $v !== null ? (float) $v : null),
            ];
        })->filter()->values();

        return response()->json($dash + ['kpis' => $kpis, 'can_manage' => $user->can('reports.manage')]);
    }
}
