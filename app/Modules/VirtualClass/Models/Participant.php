<?php

namespace App\Modules\VirtualClass\Models;

use Illuminate\Database\Eloquent\Model;

class Participant extends Model
{
    public $timestamps = false;

    protected $table = 'vc_participants';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['first_joined_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
}
