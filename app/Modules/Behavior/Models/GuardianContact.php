<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuardianContact extends Model
{
    use BelongsToSchool;

    protected $table = 'guardian_contacts';

    protected $guarded = ['id', 'school_id'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime', 'guardian_notified' => 'boolean'];
    }
}
