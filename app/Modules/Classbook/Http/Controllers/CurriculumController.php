<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Modules\Classbook\Models\CurriculumItem;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** سرفصل‌های برنامه درسی مصوب هر پایه و درس */
class CurriculumController extends CrudController
{
    protected array $searchable = ['title'];
    protected array $filterable = ['academic_year_id', 'grade_id', 'subject_id'];
    protected array $with = ['grade:id,name', 'subject:id,name', 'academicYear:id,title'];

    protected function model(): string
    {
        return CurriculumItem::class;
    }

    protected function order(Builder $query, bool $all): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();

        return [
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school)],
            'grade_id' => ['required', Rule::exists('grades', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'title' => ['required', 'string', 'max:200'],
        ];
    }
}
