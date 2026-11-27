<?php

namespace App\Modules\Content\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** فایل یا لینک پیوست یک محتوا */
class ContentFile extends Model
{
    use BelongsToSchool;

    protected $table = 'content_files';

    protected $fillable = ['item_id', 'path', 'url', 'original_name', 'mime', 'size', 'sort_order'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ContentItem::class, 'item_id');
    }

    public function isLink(): bool
    {
        return filled($this->url);
    }

    public function url(): ?string
    {
        return $this->url;
    }

    public static function purge(array $itemIds): void
    {
        foreach (static::whereIn('item_id', $itemIds)->get() as $file) {
            if ($file->path) {
                Storage::disk('local')->delete($file->path);
            }
            $file->delete();
        }
    }
}
