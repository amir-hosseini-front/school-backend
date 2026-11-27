<?php

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Meeting extends Model
{
    use BelongsToSchool;

    protected $table = 'teacher_meetings';

    public const STATUSES = ['planned', 'held', 'cancelled'];

    protected $fillable = ['title', 'date', 'start_time', 'location', 'agenda', 'minutes', 'status'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function attendees(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'teacher_meeting_staff', 'meeting_id', 'staff_id')->withPivot('attended');
    }
}
