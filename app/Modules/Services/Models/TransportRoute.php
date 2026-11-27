<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRoute extends Model
{
    use BelongsToSchool;

    protected $table = 'transport_routes';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'fee_amount' => 'float',
            'is_active' => 'boolean',
            'installments' => 'integer',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(Stop::class, 'route_id');
    }
}
