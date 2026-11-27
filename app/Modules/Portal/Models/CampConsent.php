<?php

namespace App\Modules\Portal\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رضایت‌نامه الکترونیکی ولی برای شرکت دانش‌آموز در اردو */
class CampConsent extends Model
{
    use BelongsToSchool;

    public const DECISIONS = ['approved', 'rejected'];

    protected $table = 'portal_camp_consents';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function camp(): BelongsTo
    {
        return $this->belongsTo(Camp::class, 'camp_id');
    }
}
