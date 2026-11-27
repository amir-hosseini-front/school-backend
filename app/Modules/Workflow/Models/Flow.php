<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Flow extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_flows';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
