<?php

namespace App\Modules\Structure\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    use BelongsToSchool;

    protected $fillable = ['name', 'code', 'credits'];

    protected function casts(): array
    {
        return ['credits' => 'float'];
    }
}
