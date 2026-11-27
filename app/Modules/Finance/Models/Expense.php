<?php

namespace App\Modules\Finance\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use BelongsToSchool;

    public const CATEGORIES = ['rent', 'salary', 'maintenance', 'supplies', 'transport', 'other'];

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'spent_on' => 'date:Y-m-d'];
    }
}
