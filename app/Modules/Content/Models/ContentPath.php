<?php

namespace App\Modules\Content\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** مسیر یادگیری: مجموعه‌ای مرتب از محتواها */
class ContentPath extends Model
{
    use BelongsToSchool;

    protected $table = 'content_paths';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(ContentItem::class, 'content_path_items', 'path_id', 'item_id')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order');
    }
}
