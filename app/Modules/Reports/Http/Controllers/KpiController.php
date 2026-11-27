<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Models\ReportKpi;
use App\Modules\Reports\Support\Metrics;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تعریف شاخص‌های عملکرد (KPI) و هدف هر شاخص */
class KpiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $catalog = Metrics::catalog();
        $values = Metrics::snapshot()['metrics'];

        $rows = ReportKpi::orderBy('sort_order')->orderBy('id')->get()->map(function (ReportKpi $k) use ($catalog, $values) {
            $v = $values[$k->metric] ?? null;

            return $k->toArray() + [
                'metric_label' => $catalog[$k->metric]['label'] ?? $k->metric, 'unit' => $catalog[$k->metric]['unit'] ?? '',
                'value' => $v !== null ? (float) $v : null, 'status' => Metrics::evaluate($k, $v !== null ? (float) $v : null),
            ];
        });

        return response()->json([
            'data' => $rows,
            'metrics' => collect($catalog)->filter(fn ($m) => $user->can($m['permission']))->map(fn ($m, $key) => ['key' => $key] + $m)->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $k = ReportKpi::create($this->validated($request));
        Metrics::snapshot(true);

        return response()->json($k, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $k = ReportKpi::findOrFail($id);
        $k->update($this->validated($request, $k->id));

        return response()->json($k->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        ReportKpi::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $catalog = Metrics::catalog();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('report_kpis', 'name')->where('school_id', SchoolContext::id())->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:300'],
            'metric' => ['required', Rule::in(array_keys($catalog))],
            'comparator' => ['required', Rule::in(['gte', 'lte'])],
            'target' => ['required', 'numeric'],
            'warn_threshold' => ['nullable', 'numeric'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        abort_unless($request->user()->can($catalog[$data['metric']]['permission']), 403, 'دسترسی به این شاخص را ندارید.');

        if (($data['warn_threshold'] ?? null) !== null) {
            $ok = $data['comparator'] === 'gte' ? $data['warn_threshold'] <= $data['target'] : $data['warn_threshold'] >= $data['target'];
            abort_unless($ok, 422, 'آستانهٔ هشدار باید بین «بد» و «هدف» باشد.');
        }

        return $data;
    }
}
