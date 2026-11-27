<?php

namespace App\Support\Tenancy;

use App\Models\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * هر مدلی که داده یک مدرسه است باید این trait را داشته باشد
 * (و ستون school_id در جدولش). جداسازی داده مدارس به‌صورت خودکار انجام می‌شود.
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(function (Model $model) {
            if (empty($model->school_id) && ($id = SchoolContext::id())) {
                $model->school_id = $id;
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
