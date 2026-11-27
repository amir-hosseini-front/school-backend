<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BehaviorType extends Model
{
    use BelongsToSchool;

    protected $table = 'behavior_types';

    public const KINDS = ['praise', 'warning', 'violation', 'note'];

    protected $guarded = ['id', 'school_id'];

    public function records(): HasMany
    {
        return $this->hasMany(BehaviorRecord::class, 'type_id');
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'points' => 'integer',
            'severity' => 'integer',
        ];
    }
}
