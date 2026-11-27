<?php

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StaffQualification extends Model
{
    use BelongsToSchool;

    public const LEVELS = ['diploma', 'associate', 'bachelor', 'master', 'phd', 'other'];

    protected $fillable = ['staff_id', 'level', 'field', 'institution', 'graduated_year', 'notes'];
}
