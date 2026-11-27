<?php

namespace App\Modules\Grades\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Modules\Structure\Models\Stage;

class GradingScheme extends Model
{
    use BelongsToSchool;

    public const TYPES = ['numeric', 'descriptive', 'qualitative'];

    protected $fillable = ['stage_id', 'name', 'type', 'min_score', 'max_score', 'pass_mark', 'decimals'];

    protected function casts(): array
    {
        return ['min_score' => 'float', 'max_score' => 'float', 'pass_mark' => 'float', 'decimals' => 'integer'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function levels(): HasMany
    {
        return $this->hasMany(GradingSchemeLevel::class, 'scheme_id')->orderByDesc('value');
    }
}
