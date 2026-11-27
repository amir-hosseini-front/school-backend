<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_events';

    protected $fillable = ['type', 'title', 'date', 'start_time', 'end_time', 'classroom_id', 'grade_id', 'subject_id', 'staff_id', 'room', 'online_link', 'repeat', 'repeat_until', 'notes'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'repeat_until' => 'date:Y-m-d', 'classroom_id' => 'integer', 'grade_id' => 'integer', 'subject_id' => 'integer', 'staff_id' => 'integer'];
    }
}
