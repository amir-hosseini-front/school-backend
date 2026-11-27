<?php

namespace App\Modules\Comms\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'comm_messages';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [];
    }
}
