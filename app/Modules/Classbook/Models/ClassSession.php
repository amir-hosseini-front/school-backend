<?php

namespace App\Modules\Classbook\Models;

use App\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'client_uuid', 'academic_year_id', 'classroom_id', 'subject_id', 'staff_id',
        'session_date', 'start_time', 'end_time', 'status', 'not_held_reason',
        'topic', 'content', 'curriculum_item_id', 'book_pages', 'class_exercises',
    ];

    protected function casts(): array
    {
        return ['session_date' => 'date:Y-m-d'];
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

    public function curriculumItem(): BelongsTo
    {
        return $this->belongsTo(CurriculumItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(ClassSessionAttendance::class, 'session_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClassActivity::class, 'session_id');
    }
}
