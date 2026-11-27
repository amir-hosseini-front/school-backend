<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Staff\Models\Staff;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends Model
{
    use BelongsToSchool;

    /** فیلدهایی که کاربر در پیش‌نویس می‌تواند تغییر دهد */
    protected $fillable = ['worked_hours', 'overtime_hours', 'extra_allowance', 'extra_deduction', 'notes'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'worked_hours' => 'float',
            'overtime_hours' => 'float',
            'unpaid_leave_days' => 'float',
            'insurance_percent' => 'float',
            'tax_percent' => 'float',
            'finalized_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }
}
