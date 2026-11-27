<?php

namespace App\Modules\VirtualClass\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Recording extends Model
{
    use BelongsToSchool;

    protected $table = 'vc_recordings';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['duration_seconds' => 'integer'];
    }
}
