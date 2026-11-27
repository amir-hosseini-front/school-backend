<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\Driver;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class DriverController extends ResourceController
{
    protected string $model = Driver::class;

    protected array $searchable = ['name', 'mobile', 'national_id'];

    protected string $orderBy = 'name';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'name' => ['required', 'string', 'max:150'], 'mobile' => ['nullable', 'regex:/^09\d{9}$/'], 'national_id' => ['nullable', 'digits:10'],
            'license_no' => ['nullable', 'string', 'max:40'], 'license_expires_on' => ['nullable', 'date'], 'is_active' => ['nullable', 'boolean'], 'notes' => ['nullable', 'string', 'max:300'],
        ];
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(\App\Modules\Services\Models\Vehicle::where('driver_id', $m->id)->exists(), 409, 'این راننده به خودرو اختصاص دارد؛ ابتدا آن را تغییر دهید یا راننده را غیرفعال کنید.');
    }
}
