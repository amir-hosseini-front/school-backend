<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Thread extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_threads';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }
}
