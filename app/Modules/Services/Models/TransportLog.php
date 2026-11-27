<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportLog extends Model
{
    use BelongsToSchool;

    protected $table = 'transport_logs';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'log_date' => 'date:Y-m-d',
            'logged_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Students\Models\Student::class, 'student_id');
    }
}
