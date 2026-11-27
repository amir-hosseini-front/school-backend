<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_templates';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [];
    }
}
