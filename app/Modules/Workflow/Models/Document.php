<?php

namespace App\Modules\Workflow\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    use BelongsToSchool;

    protected $table = 'wf_documents';

    protected $guarded = ['id', 'school_id'];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date:Y-m-d',
            'is_confidential' => 'boolean',
        ];
    }
}
