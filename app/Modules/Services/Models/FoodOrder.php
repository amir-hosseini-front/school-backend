<?php

namespace App\Modules\Services\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodOrder extends Model
{
    use BelongsToSchool;

    protected $table = 'food_orders';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'is_paid' => 'boolean',
            'qty' => 'integer',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(FoodMenu::class, 'menu_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Students\Models\Student::class, 'student_id');
    }
}
