<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class BehaviorPlanGoal extends Model
{
    use BelongsToSchool;

    protected $table = 'behavior_plan_goals';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['progress' => 'integer', 'due_on' => 'date:Y-m-d'];
    }
}
