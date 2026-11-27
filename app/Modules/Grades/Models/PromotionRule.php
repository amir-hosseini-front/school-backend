<?php

namespace App\Modules\Grades\Models;

use App\Modules\Structure\Models\Stage;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromotionRule extends Model
{
    use BelongsToSchool;

    protected $fillable = ['stage_id', 'min_year_average', 'max_failed_subjects', 'min_attendance_percent', 'note'];

    protected function casts(): array
    {
        return ['min_year_average' => 'float', 'min_attendance_percent' => 'float', 'max_failed_subjects' => 'integer'];
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }
}
