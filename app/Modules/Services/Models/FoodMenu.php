<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FoodMenu extends Model
{
    use BelongsToSchool;

    protected $table = 'food_menus';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'menu_date' => 'date:Y-m-d',
            'price' => 'float',
            'capacity' => 'integer',
            'order_deadline' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(FoodOrder::class, 'menu_id');
    }
}
