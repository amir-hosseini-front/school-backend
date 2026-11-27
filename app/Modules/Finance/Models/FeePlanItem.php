<?php

namespace App\Modules\Finance\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class FeePlanItem extends Model
{
    use BelongsToSchool;

    public const KINDS = ['tuition', 'registration', 'service', 'other'];

    protected $fillable = ['plan_id', 'title', 'kind', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }
}
