<?php

namespace App\Modules\VirtualClass\Models;

use Illuminate\Database\Eloquent\Model;

class Poll extends Model
{
    protected $table = 'vc_polls';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}
