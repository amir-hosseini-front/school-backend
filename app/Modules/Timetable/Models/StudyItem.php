<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StudyItem extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_study_items';

    protected $fillable = ['date', 'start_time', 'end_time', 'subject_id', 'title', 'note', 'is_done'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'is_done' => 'boolean'];
    }
}
