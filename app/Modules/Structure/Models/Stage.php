<?php

namespace App\Modules\Structure\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Stage extends Model
{
    use BelongsToSchool;

    protected $fillable = ['name', 'sort_order'];

    protected function casts(): array
    {
        return [];
    }
}
