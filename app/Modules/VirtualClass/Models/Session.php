<?php

namespace App\Modules\VirtualClass\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Session extends Model
{
    use BelongsToSchool;

    protected $table = 'vc_sessions';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'reminded_at' => 'datetime', 'allow_recording' => 'boolean', 'chat_enabled' => 'boolean', 'student_draw' => 'boolean', 'classroom_id' => 'integer', 'staff_id' => 'integer', 'min_minutes' => 'integer'];
    }
}
