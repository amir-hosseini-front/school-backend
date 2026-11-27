<?php

namespace App\Modules\Behavior\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BehaviorPlan extends Model
{
    use BelongsToSchool;

    protected $table = 'behavior_plans';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'start_on' => 'date:Y-m-d',
            'end_on' => 'date:Y-m-d',
            'visible_to_guardian' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(BehaviorPlanGoal::class, 'plan_id')->orderBy('id');
    }
}
