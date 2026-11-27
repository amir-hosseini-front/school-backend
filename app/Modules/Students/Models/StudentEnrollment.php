<?php

namespace App\Modules\Students\Models;

use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentEnrollment extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['enrolled', 'promoted', 'repeated', 'transferred_in', 'transferred_out', 'graduated', 'dropped'];

    protected $fillable = ['student_id', 'academic_year_id', 'grade_id', 'classroom_id', 'status', 'previous_school', 'notes'];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }
}
