<?php

namespace App\Modules\Finance\Models;

use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تعرفه شهریه یک پایه/کلاس در یک سال تحصیلی */
class FeePlan extends Model
{
    use BelongsToSchool;

    protected $fillable = [
        'academic_year_id', 'title', 'grade_id', 'classroom_id', 'description',
        'installment_count', 'first_due_date', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'first_due_date' => 'date:Y-m-d',
            'installment_count' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeePlanItem::class, 'plan_id')->orderBy('sort_order')->orderBy('id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }
}
