<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class SupportAction extends Model
{
    use BelongsToSchool;

    protected $table = 'support_actions';

    public const KINDS = ['educational', 'financial', 'psychological', 'other'];

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['performed_on' => 'date:Y-m-d'];
    }
}
