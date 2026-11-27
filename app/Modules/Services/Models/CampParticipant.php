<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampParticipant extends Model
{
    use BelongsToSchool;

    protected $table = 'camp_participants';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'attended' => 'boolean',
        ];
    }

    public function camp(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Portal\Models\Camp::class, 'camp_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Students\Models\Student::class, 'student_id');
    }
}
