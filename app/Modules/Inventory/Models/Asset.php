<?php

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Asset extends Model
{
    use BelongsToSchool;

    protected $table = 'assets';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date:Y-m-d',
            'warranty_expires_on' => 'date:Y-m-d',
            'purchase_cost' => 'float',
            'salvage_value' => 'float',
            'useful_life_years' => 'integer',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Staff\Models\Staff::class, 'assigned_staff_id');
    }
}
