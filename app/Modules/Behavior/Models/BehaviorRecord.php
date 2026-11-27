<?php

namespace App\Modules\Behavior\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BehaviorRecord extends Model
{
    use BelongsToSchool;

    protected $table = 'behavior_records';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date:Y-m-d',
            'visible_to_guardian' => 'boolean',
            'is_confidential' => 'boolean',
            'points' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(BehaviorType::class, 'type_id');
    }
}
