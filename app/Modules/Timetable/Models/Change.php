<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Change extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_changes';

    protected $fillable = ['date', 'classroom_id', 'period_id', 'type', 'subject_id', 'staff_id', 'room', 'online_link', 'start_time', 'end_time', 'reason'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'classroom_id' => 'integer', 'period_id' => 'integer', 'subject_id' => 'integer', 'staff_id' => 'integer'];
    }
}
