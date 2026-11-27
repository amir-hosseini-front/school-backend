<?php

namespace App\Modules\Structure\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
    use BelongsToSchool;

    protected $fillable = ['stage_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return [];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }
}
