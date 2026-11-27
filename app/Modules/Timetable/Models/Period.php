<?php

namespace App\Modules\Timetable\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    use BelongsToSchool;

    protected $table = 'timetable_periods';

    protected $fillable = ['name', 'kind', 'start_time', 'end_time', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
