<?php

namespace App\Modules\Grades\Models;

use Illuminate\Database\Eloquent\Model;

class GradingSchemeLevel extends Model
{
    public $timestamps = false;

    protected $fillable = ['scheme_id', 'label', 'value', 'sort_order'];

    protected function casts(): array
    {
        return ['value' => 'float'];
    }
}
