<?php

namespace App\Modules\Portal\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** اردو یا بازدید آموزشی مدرسه */
class Camp extends Model
{
    use BelongsToSchool;

    public const STATUSES = ['draft', 'published', 'closed'];

    protected $table = 'portal_camps';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'consent_deadline' => 'date:Y-m-d',
            'cost' => 'float',
        ];
    }

    public function consents(): HasMany
    {
        return $this->hasMany(CampConsent::class, 'camp_id');
    }
}
