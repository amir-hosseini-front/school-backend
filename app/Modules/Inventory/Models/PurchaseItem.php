<?php

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    use BelongsToSchool;

    protected $table = 'purchase_request_items';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'unit_cost' => 'float',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'request_id');
    }

    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }
}
