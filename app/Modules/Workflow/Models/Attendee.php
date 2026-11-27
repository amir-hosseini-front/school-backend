<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendee extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_meeting_attendees';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'present' => 'boolean',
            'signed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
