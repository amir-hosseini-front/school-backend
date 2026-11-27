<?php

namespace App\Modules\VirtualClass\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    public $timestamps = false;

    protected $table = 'vc_messages';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'answered_at' => 'datetime'];
    }
}
