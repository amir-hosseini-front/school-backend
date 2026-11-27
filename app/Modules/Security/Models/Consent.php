<?php

namespace App\Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;

class Consent extends Model
{
    protected $table = 'security_consents';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_active' => 'boolean', 'version' => 'integer'];
    }
}
