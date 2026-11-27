<?php

namespace App\Modules\Grades\Models;

use Illuminate\Database\Eloquent\Model;

class ExamScore extends Model
{
    public const STATUSES = ['scored', 'absent_excused', 'absent_unexcused', 'exempt'];

    protected $fillable = ['exam_id', 'student_id', 'score', 'level_id', 'status', 'makeup_status', 'note'];

    protected function casts(): array
    {
        return ['score' => 'float'];
    }
}
