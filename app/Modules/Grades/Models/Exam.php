<?php

namespace App\Modules\Grades\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Modules\Structure\Models\Term;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use BelongsToSchool;

    protected $fillable = ['term_id', 'classroom_id', 'subject_id', 'assessment_type_id', 'title', 'exam_date', 'max_score', 'weight', 'period'];

    protected function casts(): array
    {
        return [
            'exam_date' => 'date:Y-m-d',
            'max_score' => 'float',
            'weight' => 'float',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AssessmentType::class, 'assessment_type_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ExamScore::class);
    }
}
