<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassEnrollment extends Model
{
    use BelongsToSchool;

    protected $table = 'class_enrollments';

    protected $guarded = ['id', 'school_id'];

    public function serviceClass(): BelongsTo
    {
        return $this->belongsTo(ServiceClass::class, 'class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Students\Models\Student::class, 'student_id');
    }
}
