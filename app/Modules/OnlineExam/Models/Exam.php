<?php

namespace App\Modules\OnlineExam\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Student;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use BelongsToSchool;

    protected $table = 'online_exams';

    protected $fillable = [
        'title', 'description', 'mode', 'starts_at', 'ends_at', 'duration_minutes', 'shuffle_questions',
        'shuffle_options', 'negative_ratio', 'show_result', 'show_answers', 'max_attempts', 'track_activity', 'target',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'show_answers' => 'boolean',
            'track_activity' => 'boolean',
            'is_published' => 'boolean',
            'negative_ratio' => 'float',
            'total_points' => 'float',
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
        return $this->belongsToMany(Student::class, 'online_exam_students', 'exam_id', 'student_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class, 'exam_id')->orderBy('sort_order')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class, 'exam_id');
    }

    /** دانش‌آموزانی که آزمون برایشان تعریف شده */
    public function targetedStudents()
    {
        $query = $this->target === 'class'
            ? Student::inClassroom($this->classroom_id)
            : Student::whereIn('id', $this->students()->select('students.id'));

        return $query->where('status', 'active');
    }
}
