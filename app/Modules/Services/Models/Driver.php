<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Driver extends Model
{
    use BelongsToSchool;

    protected $table = 'transport_drivers';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'license_expires_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }
}
