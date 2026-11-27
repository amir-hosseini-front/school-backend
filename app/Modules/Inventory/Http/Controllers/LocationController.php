<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\Asset;
use App\Modules\Inventory\Models\Location;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class LocationController extends ResourceController
{
    protected string $model = Location::class;

    protected array $searchable = ['name'];

    protected array $with = ['parent'];

    protected string $orderBy = 'name';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'kind' => ['required', 'in:building,room,storage'], 'parent_id' => ['nullable', 'integer', 'exists:inventory_locations,id', 'not_in:'.($m?->id ?? 0)], 'notes' => ['nullable', 'string', 'max:300']];
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(Asset::where('location_id', $m->id)->exists() || Location::where('parent_id', $m->id)->exists(), 409, 'در این مکان اموال یا زیرمکان ثبت شده است.');
    }
}
