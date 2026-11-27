<?php

namespace App\Modules\Homework\Models;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeworkSubmission extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'is_late' => 'boolean',
            'score' => 'float',
            'auto_score' => 'float',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'extension_until' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function homework(): BelongsTo
    {
        return $this->belongsTo(Homework::class);
    }
}
