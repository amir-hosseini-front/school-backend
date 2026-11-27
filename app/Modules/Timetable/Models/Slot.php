<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Slot extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_slots';

    protected $fillable = ['classroom_id', 'day', 'period_id', 'subject_id', 'staff_id', 'room', 'online_link', 'kind', 'note'];

    protected function casts(): array
    {
        return ['day' => 'integer', 'classroom_id' => 'integer', 'period_id' => 'integer', 'subject_id' => 'integer', 'staff_id' => 'integer'];
    }
}
