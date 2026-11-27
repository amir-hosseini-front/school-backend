<?php

namespace App\Modules\Finance\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** شهریه یک دانش‌آموز (از تعرفه نمونه‌سازی شده) */
class StudentFee extends Model
{
    use BelongsToSchool;

    protected $table = 'student_fees';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'total_amount' => 'float',
            'discount_amount' => 'float',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FeePlan::class, 'plan_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(FeeInstallment::class, 'student_fee_id')->orderBy('seq');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'student_fee_id')->orderByDesc('paid_at');
    }

    /** مبلغ قابل پرداخت */
    public function payable(): float
    {
        return max(0, (float) $this->total_amount - (float) $this->discount_amount);
    }
}
