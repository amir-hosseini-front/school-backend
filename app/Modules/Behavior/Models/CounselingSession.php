<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CounselingSession extends Model
{
    use BelongsToSchool;

    protected $table = 'counseling_sessions';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'session_at' => 'datetime',
            'follow_up_on' => 'date:Y-m-d',
            'duration_minutes' => 'integer',
        ];
    }
}
