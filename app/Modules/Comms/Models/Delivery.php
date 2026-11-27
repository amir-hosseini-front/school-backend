<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_deliveries';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'acked_at' => 'datetime'];
    }

    public function broadcast(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Broadcast::class, 'broadcast_id');
    }
}
