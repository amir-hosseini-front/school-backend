<?php

namespace App\Modules\Attendance\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class DailyAttendance extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['present', 'late', 'excused', 'unexcused'];

    protected $table = 'daily_attendances';

    protected $fillable = ['status', 'arrival_time', 'departure_time', 'late_minutes', 'early_leave', 'reason'];

    protected function casts(): array
    {
        return ['attendance_date' => 'date:Y-m-d', 'early_leave' => 'boolean'];
    }
}
