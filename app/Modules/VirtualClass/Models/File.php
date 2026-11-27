<?php

namespace App\Modules\VirtualClass\Models;

use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    protected $table = 'vc_files';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [];
    }
}
