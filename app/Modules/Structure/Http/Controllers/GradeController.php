<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\Grade;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class GradeController extends CrudController
{
    protected array $filterable = ['stage_id'];
    protected array $with = ['stage'];

    protected function model(): string
    {
        return Grade::class;
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'stage_id' => ['required', Rule::exists('stages', 'id')->where('school_id', SchoolContext::id())],
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
