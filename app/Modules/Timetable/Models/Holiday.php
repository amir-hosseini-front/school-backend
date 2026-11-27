<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_holidays';

    protected $fillable = ['date_from', 'date_to', 'title', 'kind', 'classroom_id'];

    protected function casts(): array
    {
        return ['date_from' => 'date:Y-m-d', 'date_to' => 'date:Y-m-d', 'classroom_id' => 'integer'];
    }
}
