<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * ثبت خودکار تاریخچه تغییرات (ایجاد، ویرایش، حذف) در جدول audit_logs.
 * فیلدهایی که نباید ثبت شوند را با auditSkip() در مدل برگردانید.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $m) {
            AuditLog::record($m, 'created', [], static::auditFilter($m, $m->getAttributes()));
        });

        static::updated(function (Model $m) {
            $new = static::auditFilter($m, $m->getChanges());
            if (! $new) {
                return;
            }
            AuditLog::record($m, 'updated', array_intersect_key($m->getOriginal(), $new), $new);
        });

        static::deleted(function (Model $m) {
            AuditLog::record($m, 'deleted', static::auditFilter($m, $m->getOriginal()), []);
        });
    }

    public function auditSkip(): array
    {
        return [];
    }

    protected static function auditFilter(Model $m, array $attributes): array
    {
        return Arr::except($attributes, array_merge(['id', 'school_id', 'created_at', 'updated_at'], $m->auditSkip()));
    }
}
