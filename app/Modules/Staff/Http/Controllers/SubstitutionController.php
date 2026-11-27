<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Models\Substitution;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** ثبت جانشین معلم غایب */
class SubstitutionController extends CrudController
{
    protected array $filterable = ['date', 'absent_staff_id', 'substitute_staff_id', 'classroom_id'];
    protected array $with = [
        'absentStaff:id,first_name,last_name', 'substituteStaff:id,first_name,last_name',
        'classroom:id,name', 'subject:id,name',
    ];

    protected function model(): string
    {
        return Substitution::class;
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $match = fn (Builder $s) => $s->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%");

        $query->where(fn (Builder $w) => $w->whereHas('absentStaff', $match)->orWhereHas('substituteStaff', $match));
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();
        $staffExists = Rule::exists('staff', 'id')->where('school_id', $school);

        return [
            'date' => ['required', 'date'],
            'absent_staff_id' => ['required', $staffExists],
            'substitute_staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', $school), 'different:absent_staff_id'],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'period' => ['nullable', 'string', 'max:50'],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
