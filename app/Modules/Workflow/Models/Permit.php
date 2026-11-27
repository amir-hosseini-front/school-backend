<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Permit extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_permits';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date:Y-m-d',
            'expires_on' => 'date:Y-m-d',
        ];
    }
}
