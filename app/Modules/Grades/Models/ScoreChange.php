<?php

namespace App\Modules\Grades\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ScoreChange extends Model
{
    use BelongsToSchool;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'old_score' => 'float', 'new_score' => 'float'];
    }
}
