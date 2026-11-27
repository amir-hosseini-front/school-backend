<?php

namespace App\Modules\Behavior\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CounselingCase extends Model
{
    use BelongsToSchool;

    protected $table = 'counseling_cases';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'opened_on' => 'date:Y-m-d',
            'closed_on' => 'date:Y-m-d',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(CounselingSession::class, 'case_id')->orderByDesc('session_at');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(CounselingReferral::class, 'case_id')->orderByDesc('id');
    }

    public function plans(): HasMany
    {
        return $this->hasMany(BehaviorPlan::class, 'case_id');
    }
}
