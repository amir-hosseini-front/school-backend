<?php

namespace App\Modules\Classbook\Models;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassSessionAttendance extends Model
{
    public $timestamps = false;

    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    protected $fillable = ['session_id', 'student_id', 'status', 'participation', 'note'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
