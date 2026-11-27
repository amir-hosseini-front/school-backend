<?php

namespace App\Modules\Comms\Models;

use Illuminate\Database\Eloquent\Model;

class SurveyResponse extends Model
{
    protected $table = 'comm_survey_responses';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
