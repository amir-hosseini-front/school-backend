<?php

namespace App\Modules\OnlineExam\Models;

use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سؤال بانک سؤال مدرسه */
class Question extends Model
{
    use BelongsToSchool;

    protected $table = 'qb_questions';

    protected $fillable = [
        'subject_id', 'grade_id', 'chapter', 'topic', 'type', 'text', 'data', 'explanation',
        'default_points', 'difficulty',
    ];

    protected $hidden = ['media_path'];

    protected $appends = ['has_media'];

    protected function casts(): array
    {
        return ['data' => 'array', 'default_points' => 'float'];
    }

    public function getHasMediaAttribute(): bool
    {
        return ! empty($this->media_path);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }
}
