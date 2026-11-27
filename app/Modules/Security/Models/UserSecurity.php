<?php

namespace App\Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;

/** وضعیت امنیتی کاربر: دومرحله‌ای، تغییر اجباری رمز */
class UserSecurity extends Model
{
    protected $table = 'security_user_settings';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    /** ردیف موجود، یا نمونهٔ ذخیره‌نشده (با save() ساخته می‌شود) */
    public static function forUser(int $userId): self
    {
        return static::query()->find($userId) ?? new static(['user_id' => $userId]);
    }

    public function twoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && ! empty($this->two_factor_secret);
    }
}
