<?php

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StaffResponsibility extends Model
{
    use BelongsToSchool;

    protected $fillable = ['staff_id', 'title', 'description', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }
}
