<?php

namespace App\Modules\OnlineExam\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نسخه‌ای از سؤال که داخل آزمون ثبت شده است */
class ExamQuestion extends Model
{
    protected $table = 'online_exam_questions';

    public $timestamps = false;

    protected $fillable = ['sort_order', 'type', 'text', 'data', 'explanation', 'points'];

    protected $hidden = ['media_path'];

    protected $appends = ['has_media'];

    public function getHasMediaAttribute(): bool
    {
        return ! empty($this->media_path);
    }

    protected function casts(): array
    {
        return ['data' => 'array', 'points' => 'float'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }
}
