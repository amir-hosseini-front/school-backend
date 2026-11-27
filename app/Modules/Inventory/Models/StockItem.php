<?php

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockItem extends Model
{
    use BelongsToSchool;

    protected $table = 'stock_items';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'min_stock' => 'float',
            'unit_cost' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
