<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Meeting extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_meetings';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'booked_at' => 'datetime', 'staff_id' => 'integer'];
    }
}
