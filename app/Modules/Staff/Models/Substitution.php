<?php

namespace App\Modules\Staff\Models;

use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Substitution extends Model
{
    use BelongsToSchool;

    protected $fillable = ['date', 'absent_staff_id', 'substitute_staff_id', 'classroom_id', 'subject_id', 'period', 'reason', 'notes'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function absentStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'absent_staff_id');
    }

    public function substituteStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'substitute_staff_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
