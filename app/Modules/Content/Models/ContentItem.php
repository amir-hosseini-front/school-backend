<?php

namespace App\Modules\Content\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Grade;
use App\Modules\Structure\Models\Subject;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** یک محتوای آموزشی (جزوه، فیلم، لینک، فلش‌کارت و…) */
class ContentItem extends Model
{
    use BelongsToSchool;

    public const KINDS = ['document', 'video', 'audio', 'presentation', 'book', 'link', 'flashcards'];

    protected $table = 'content_items';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'allow_download' => 'boolean',
            'cards' => 'array',
        ];
    }

    public function files(): HasMany
    {
        return $this->hasMany(ContentFile::class, 'item_id')->orderBy('sort_order')->orderBy('id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function progress(): HasMany
    {
        return $this->hasMany(ContentProgress::class, 'item_id');
    }
}
