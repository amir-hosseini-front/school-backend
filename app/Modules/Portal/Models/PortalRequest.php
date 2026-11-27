<?php

namespace App\Modules\Portal\Models;

use App\Modules\Students\Models\Student;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** درخواست والدین: صدور گواهی، مرخصی یا رزرو وقت ملاقات */
class PortalRequest extends Model
{
    use BelongsToSchool, Auditable;

    public const TYPES = ['certificate', 'leave', 'meeting'];
    public const STATUSES = ['pending', 'approved', 'rejected', 'canceled'];

    protected $table = 'portal_requests';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'from_date' => 'date:Y-m-d',
            'to_date' => 'date:Y-m-d',
            'preferred_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
