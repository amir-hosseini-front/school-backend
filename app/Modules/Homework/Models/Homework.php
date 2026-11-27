<?php

namespace App\Modules\Homework\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Homework extends Model
{
    use BelongsToSchool;

    protected $table = 'homeworks';

    protected $fillable = [
        'title', 'description', 'kind', 'assigned_on', 'due_at', 'max_score', 'allow_resubmit',
        'target', 'remind_hours', 'recurrence',
    ];

    protected function casts(): array
    {
        return [
            'assigned_on' => 'date:Y-m-d',
            'due_at' => 'datetime',
            'max_score' => 'float',
            'allow_resubmit' => 'boolean',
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

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'homework_students');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(HomeworkQuestion::class)->orderBy('sort_order');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class);
    }

    /** دانش‌آموزانی که این تکلیف برایشان تعریف شده */
    public function targetedStudents()
    {
        $query = $this->target === 'class'
            ? Student::inClassroom($this->classroom_id)
            : Student::whereIn('id', $this->students()->select('students.id'));

        return $query->where('status', 'active');
    }
}
