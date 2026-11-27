<?php

namespace App\Modules\Staff\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class StaffTraining extends Model
{
    use BelongsToSchool;

    protected $fillable = ['staff_id', 'title', 'provider', 'hours', 'completed_on', 'certificate_no', 'notes'];

    protected function casts(): array
    {
        return ['completed_on' => 'date:Y-m-d', 'hours' => 'float'];
    }
}
