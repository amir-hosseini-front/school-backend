<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meeting extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_meetings';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(Attendee::class, 'meeting_id');
    }

    public function chair(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'chair_id');
    }

    public function secretary(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'secretary_id');
    }
}
