<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Survey extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_surveys';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'questions' => 'array', 'anonymous' => 'boolean', 'closes_at' => 'datetime'];
    }
}
