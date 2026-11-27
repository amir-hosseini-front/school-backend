<?php

namespace App\Modules\Inventory\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Handover extends Model
{
    use BelongsToSchool;

    protected $table = 'asset_handovers';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'handed_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Staff\Models\Staff::class, 'staff_id');
    }
}
