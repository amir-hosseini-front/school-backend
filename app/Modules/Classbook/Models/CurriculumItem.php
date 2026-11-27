<?php

namespace App\Modules\Classbook\Models;

use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumItem extends Model
{
    use BelongsToSchool;

    protected $fillable = ['academic_year_id', 'grade_id', 'subject_id', 'sort_order', 'title'];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
