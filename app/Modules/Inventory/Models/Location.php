<?php

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends Model
{
    use BelongsToSchool;

    protected $table = 'inventory_locations';

    protected $guarded = ['id', 'school_id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }
}
