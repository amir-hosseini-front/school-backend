<?php

namespace App\Modules\Classbook\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ClassActivity extends Model
{
    use BelongsToSchool;

    protected $fillable = ['classroom_id', 'subject_id', 'session_id', 'type', 'title', 'description', 'activity_date'];

    protected function casts(): array
    {
        return ['activity_date' => 'date:Y-m-d'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'class_activity_student', 'activity_id', 'student_id');
    }
}
