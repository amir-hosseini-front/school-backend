<?php

namespace App\Modules\Reports\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ReportKpi extends Model
{
    use BelongsToSchool;

    protected $table = 'report_kpis';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'target' => 'float',
            'warn_threshold' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
