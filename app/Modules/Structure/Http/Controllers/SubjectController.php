<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\Subject;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class SubjectController extends CrudController
{
    protected array $searchable = ['name', 'code'];

    protected function model(): string
    {
        return Subject::class;
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('subjects', 'code')->where('school_id', SchoolContext::id())->ignore($record?->id),
            ],
            'credits' => ['nullable', 'numeric', 'min:0', 'max:99'],
        ];
    }
}
