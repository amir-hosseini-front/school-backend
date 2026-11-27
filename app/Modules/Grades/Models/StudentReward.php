<?php

namespace App\Modules\Grades\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StudentReward extends Model
{
    use BelongsToSchool;

    protected $fillable = ['student_id', 'kind', 'title', 'points', 'reward_date'];

    protected function casts(): array
    {
        return ['reward_date' => 'date:Y-m-d'];
    }
}
