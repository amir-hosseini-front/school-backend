<?php

namespace App\Modules\Content\Models;

use App\Modules\Students\Models\Student;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentProgress extends Model
{
    use BelongsToSchool;

    protected $table = 'content_progress';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'last_viewed_at' => 'datetime',
            'completed_at' => 'datetime',
            'percent' => 'integer',
            'seconds' => 'integer',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'item_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
