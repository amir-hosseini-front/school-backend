<?php

namespace App\Modules\OnlineExam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAnswer extends Model
{
    protected $table = 'online_exam_answers';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'is_blank' => 'boolean',
            'is_correct' => 'boolean',
            'needs_manual' => 'boolean',
            'score' => 'float',
        ];
    }

    public function examQuestion(): BelongsTo
    {
        return $this->belongsTo(ExamQuestion::class, 'exam_question_id');
    }
}
