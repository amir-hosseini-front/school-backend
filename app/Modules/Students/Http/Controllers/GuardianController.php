<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Models\Guardian;
use App\Support\Digits;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GuardianController extends CrudController
{
    protected array $searchable = ['first_name', 'last_name', 'national_id', 'mobile'];

    protected function model(): string
    {
        return Guardian::class;
    }

    protected function beforeValidation(Request $request): void
    {
        $request->merge(Digits::normalize($request->all(), ['national_id', 'mobile']));
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'national_id' => [
                'nullable', 'digits:10',
                Rule::unique('guardians', 'national_id')->where('school_id', SchoolContext::id())->ignore($record?->id),
            ],
            'mobile' => ['nullable', 'regex:/^09\d{9}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'job' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }
}
