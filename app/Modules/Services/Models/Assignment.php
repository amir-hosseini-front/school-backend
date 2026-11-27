<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends Model
{
    use BelongsToSchool;

    protected $table = 'transport_assignments';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'started_on' => 'date:Y-m-d',
            'ended_on' => 'date:Y-m-d',
            'fee_amount' => 'float',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Students\Models\Student::class, 'student_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'stop_id');
    }
}
