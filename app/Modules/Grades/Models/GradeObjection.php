<?php

namespace App\Modules\Grades\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeObjection extends Model
{
    use BelongsToSchool;

    protected $fillable = ['exam_id', 'student_id', 'reason'];

    protected function casts(): array
    {
        return ['new_score' => 'float', 'decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
