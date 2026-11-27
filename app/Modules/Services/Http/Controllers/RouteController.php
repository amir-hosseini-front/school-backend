<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\Stop;
use App\Modules\Services\Models\TransportRoute;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** مسیرهای سرویس و ایستگاه‌ها */
class RouteController extends ResourceController
{
    protected string $model = TransportRoute::class;

    protected array $searchable = ['name'];

    protected array $with = ['vehicle.driver', 'stops'];

    protected string $orderBy = 'name';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'vehicle_id' => ['nullable', 'integer', 'exists:transport_vehicles,id'],
            'fee_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'installments' => ['nullable', 'integer', 'min:1', 'max:12'],
            'morning_time' => ['nullable', 'date_format:H:i'], 'afternoon_time' => ['nullable', 'date_format:H:i'], 'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function present(Model $m): mixed
    {
        $arr = $m->toArray();
        $arr['assigned'] = Assignment::where('route_id', $m->id)->where('status', 'active')->count();
        $arr['capacity'] = $m->vehicle?->capacity;

        return $arr;
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(Assignment::where('route_id', $m->id)->exists(), 409, 'برای این مسیر دانش‌آموز ثبت شده است؛ آن را غیرفعال کنید.');
    }

    public function storeStop(Request $request, int $id): JsonResponse
    {
        $route = TransportRoute::findOrFail($id);
        $d = $request->validate(['name' => ['required', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:300'], 'pickup_time' => ['nullable', 'date_format:H:i'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $stop = Stop::create($d + ['route_id' => $route->id, 'sort_order' => $d['sort_order'] ?? ($route->stops()->max('sort_order') + 1)]);

        return response()->json($stop, 201);
    }

    public function updateStop(Request $request, int $stopId): JsonResponse
    {
        $stop = Stop::findOrFail($stopId);
        $stop->update($request->validate(['name' => ['required', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:300'], 'pickup_time' => ['nullable', 'date_format:H:i'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:999']]));

        return response()->json($stop->fresh());
    }

    public function destroyStop(int $stopId): JsonResponse
    {
        $stop = Stop::findOrFail($stopId);
        abort_if(Assignment::where('stop_id', $stop->id)->where('status', 'active')->exists(), 409, 'دانش‌آموزی به این ایستگاه اختصاص دارد.');
        $stop->delete();

        return response()->json(null, 204);
    }
}
