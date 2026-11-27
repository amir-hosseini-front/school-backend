<?php

namespace App\Support\Audit;

use App\Models\User;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['diff' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(Model $model, string $event, array $old = [], array $new = []): void
    {
        static::create([
            'school_id' => $model->school_id ?? SchoolContext::id(),
            'user_id' => Auth::id(),
            'auditable_type' => get_class($model),
            'auditable_id' => $model->getKey(),
            'event' => $event,
            'diff' => ['old' => $old, 'new' => $new],
            'created_at' => now(),
        ]);
    }

    /** ثبت یک رویداد توضیحی (مثلاً افزودن ولی) */
    public static function note(Model $model, string $event, array $data = []): void
    {
        static::record($model, $event, [], $data);
    }
}
