<?php

namespace App\Modules\Homework\Models;

use Illuminate\Database\Eloquent\Model;

class HomeworkQuestion extends Model
{
    public $timestamps = false;

    protected $fillable = ['homework_id', 'sort_order', 'text', 'options', 'correct_index', 'points'];

    protected function casts(): array
    {
        return ['options' => 'array', 'points' => 'float', 'correct_index' => 'integer'];
    }
}
