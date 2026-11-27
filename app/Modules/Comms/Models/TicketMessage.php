<?php

namespace App\Modules\Comms\Models;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    protected $table = 'comm_ticket_messages';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }
}
