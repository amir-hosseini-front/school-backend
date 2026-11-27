<?php

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLeave extends Model
{
    use BelongsToSchool;

    public const TYPES = ['annual', 'sick', 'unpaid', 'mission', 'late', 'other'];

    protected $fillable = ['staff_id', 'type', 'starts_on', 'ends_on', 'minutes', 'reason'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'decided_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }
}
