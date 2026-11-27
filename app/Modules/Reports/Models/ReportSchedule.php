<?php

namespace App\Modules\Reports\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReportSchedule extends Model
{
    use BelongsToSchool;

    protected $table = 'report_schedules';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'recipient_user_ids' => 'array',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }
}
