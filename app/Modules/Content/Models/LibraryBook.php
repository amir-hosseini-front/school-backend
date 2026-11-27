<?php

namespace App\Modules\Content\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class LibraryBook extends Model
{
    use BelongsToSchool;

    public const CATEGORIES = ['story', 'science', 'reference', 'religion', 'art', 'other'];

    protected $table = 'library_books';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'copies_total' => 'integer',
            'copies_available' => 'integer',
            'year' => 'integer',
        ];
    }
}
