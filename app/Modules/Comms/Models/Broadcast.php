<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Broadcast extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_broadcasts';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'channels' => 'array', 'scheduled_at' => 'datetime', 'sent_at' => 'datetime', 'requires_ack' => 'boolean'];
    }

    public function deliveries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Delivery::class, 'broadcast_id');
    }
}
