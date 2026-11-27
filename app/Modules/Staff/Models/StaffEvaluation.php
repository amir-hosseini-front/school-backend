<?php

namespace App\Modules\Staff\Models;

use App\Models\User;
use App\Modules\Structure\Models\AcademicYear;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffEvaluation extends Model
{
    use BelongsToSchool;

    /** معیارهای ارزیابی (هر کدام نمره ۱ تا ۵) */
    public const CRITERIA = [
        'subject_mastery' => 'تسلط علمی',
        'teaching_method' => 'روش تدریس',
        'class_management' => 'مدیریت کلاس',
        'discipline' => 'انضباط و وقت‌شناسی',
        'student_relations' => 'ارتباط با دانش‌آموزان و اولیا',
        'teamwork' => 'همکاری با همکاران',
    ];

    protected $fillable = ['staff_id', 'academic_year_id', 'evaluated_on', 'scores', 'overall_score', 'strengths', 'improvements'];

    protected function casts(): array
    {
        return ['evaluated_on' => 'date:Y-m-d', 'scores' => 'array', 'overall_score' => 'float'];
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
