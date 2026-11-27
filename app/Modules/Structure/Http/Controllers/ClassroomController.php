<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\Classroom;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class ClassroomController extends CrudController
{
    protected array $filterable = ['academic_year_id', 'grade_id', 'type'];
    protected array $with = ['academicYear', 'grade'];

    protected function model(): string
    {
        return Classroom::class;
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();

        return [
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school)],
            'grade_id' => ['required', Rule::exists('grades', 'id')->where('school_id', $school)],
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'type' => ['required', Rule::in(['main', 'remedial', 'private', 'extracurricular'])],
            'is_active' => ['boolean'],
        ];
    }
}
