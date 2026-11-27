<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * توجه: روی User عمداً SchoolScope اعمال نشده است
 * (احراز هویت با توکن هنگام یافتن کاربر دچار حلقه می‌شود).
 * فهرست کاربران را در کنترلر با where('school_id') محدود کنید.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasRoles;

    protected $guard_name = 'web';

    protected $fillable = ['school_id', 'name', 'mobile', 'email', 'username', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
