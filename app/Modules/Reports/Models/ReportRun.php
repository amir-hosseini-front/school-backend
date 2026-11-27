<?php

namespace App\Modules\Reports\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReportRun extends Model
{
    use BelongsToSchool;

    protected $table = 'report_runs';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'summary' => 'array',
            'recipient_user_ids' => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
