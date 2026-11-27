<?php

namespace App\Modules\Comms\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use BelongsToSchool;

    protected $table = 'comm_settings';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['allow_parent_message' => 'boolean', 'allow_student_message' => 'boolean', 'urgent_bypass' => 'boolean', 'sms_enabled' => 'boolean', 'email_enabled' => 'boolean'];
    }
}
