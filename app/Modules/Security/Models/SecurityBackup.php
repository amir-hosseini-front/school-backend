<?php

namespace App\Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityBackup extends Model
{
    protected $table = 'security_backups';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'rows_count' => 'integer', 'restored_at' => 'datetime'];
    }
}
