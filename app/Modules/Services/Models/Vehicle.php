<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vehicle extends Model
{
    use BelongsToSchool;

    protected $table = 'transport_vehicles';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'insurance_expires_on' => 'date:Y-m-d',
            'inspection_expires_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}
