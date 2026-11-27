<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Staff\Models\Staff;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends Model
{
    use BelongsToSchool;

    protected $table = 'payroll_contracts';

    protected $fillable = [
        'staff_id', 'pay_type', 'base_salary', 'hourly_rate', 'overtime_rate',
        'insurance_percent', 'tax_percent', 'starts_on', 'ends_on', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'hourly_rate' => 'integer',
            'overtime_rate' => 'integer',
            'insurance_percent' => 'float',
            'tax_percent' => 'float',
            'starts_on' => 'date:Y-m-d',
            'ends_on' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContractItem::class, 'contract_id');
    }
}
