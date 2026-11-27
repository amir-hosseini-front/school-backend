<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\TransportRoute;
use App\Modules\Services\Models\Vehicle;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class VehicleController extends ResourceController
{
    protected string $model = Vehicle::class;

    protected array $searchable = ['plate', 'model'];

    protected array $with = ['driver'];

    protected string $orderBy = 'plate';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'plate' => ['required', 'string', 'max:30', $this->unique('transport_vehicles', 'plate', $m)], 'model' => ['nullable', 'string', 'max:80'], 'color' => ['nullable', 'string', 'max:30'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'], 'driver_id' => ['nullable', 'integer', 'exists:transport_drivers,id'],
            'insurance_expires_on' => ['nullable', 'date'], 'inspection_expires_on' => ['nullable', 'date'], 'is_active' => ['nullable', 'boolean'], 'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        if ($m && isset($d['capacity'])) {
            $used = Assignment::where('status', 'active')->whereIn('route_id', TransportRoute::where('vehicle_id', $m->id)->pluck('id'))->count();
            abort_if($d['capacity'] < $used, 422, 'ظرفیت کمتر از تعداد دانش‌آموزان فعلی مسیرهای این خودرو ('.$used.') است.');
        }
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(TransportRoute::where('vehicle_id', $m->id)->exists(), 409, 'این خودرو به مسیر اختصاص دارد؛ آن را غیرفعال کنید.');
    }
}
