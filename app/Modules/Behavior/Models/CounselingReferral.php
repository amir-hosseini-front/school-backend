<?php

namespace App\Modules\Behavior\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class CounselingReferral extends Model
{
    use BelongsToSchool;

    protected $table = 'counseling_referrals';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['referred_at' => 'datetime', 'accepted_at' => 'datetime'];
    }
}
