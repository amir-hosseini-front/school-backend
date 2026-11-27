<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Correspondence extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_correspondences';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'letter_date' => 'date:Y-m-d',
            'is_confidential' => 'boolean',
        ];
    }
}
