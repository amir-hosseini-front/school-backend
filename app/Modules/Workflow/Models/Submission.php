<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Submission extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_submissions';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'form_snapshot' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'form_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(Step::class, 'submission_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }
}
