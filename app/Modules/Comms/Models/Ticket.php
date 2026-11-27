<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_tickets';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'last_activity_at' => 'datetime'];
    }
}
