<?php

namespace App\Modules\Classbook\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Attachment extends Model
{
    use BelongsToSchool;

    protected $table = 'classbook_attachments';

    protected $fillable = ['attachable_type', 'attachable_id', 'path', 'original_name', 'mime', 'size'];

    protected $hidden = ['path'];
}
