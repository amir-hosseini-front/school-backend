<?php

namespace App\Modules\Grades\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AssessmentType extends Model
{
    use BelongsToSchool;

    public const KINDS = ['oral', 'written', 'practical', 'continuous', 'final', 'other'];

    protected $fillable = ['name', 'kind', 'default_weight', 'period', 'sort_order'];

    protected function casts(): array
    {
        return ['default_weight' => 'float'];
    }
}
