<?php

namespace App\Modules\Attendance\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class AttendanceAttachment extends Model
{
    use BelongsToSchool;

    protected $fillable = ['attachable_type', 'attachable_id', 'path', 'original_name', 'mime', 'size'];

    protected $hidden = ['path'];
}
