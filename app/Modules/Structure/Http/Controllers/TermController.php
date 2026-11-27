<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\Term;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class TermController extends CrudController
{
    protected array $searchable = ['title'];
    protected array $filterable = ['academic_year_id'];
    protected array $with = ['academicYear'];

    protected function model(): string
    {
        return Term::class;
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', SchoolContext::id())],
            'title' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ];
    }
}
