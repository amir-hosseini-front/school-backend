<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class BuffetItem extends Model
{
    use BelongsToSchool;

    protected $table = 'buffet_items';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
