<?php

namespace App\Modules\Students\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** عمداً Auditable نیست تا محتوای پزشکی در تاریخچه عمومی پرونده نیاید. */
class StudentMedical extends Model
{
    use BelongsToSchool;

    protected $table = 'student_medical';

    protected $fillable = [
        'student_id', 'blood_type', 'allergies', 'conditions', 'medications',
        'special_needs', 'special_permissions', 'notes',
    ];
}
