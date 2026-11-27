<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\FoodAllergy;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** حساسیت‌های غذایی دانش‌آموزان (اطلاعات حساس؛ فقط services.allergies) */
class AllergyController extends ResourceController
{
    protected string $model = FoodAllergy::class;

    protected array $with = ['student:id,first_name,last_name,student_code'];

    protected array $filters = ['student_id' => 'student_id', 'severity' => 'severity'];

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'allergen' => ['required', 'string', 'max:100', Rule::unique('food_allergies', 'allergen')->where('student_id', $r->input('student_id'))->ignore($m?->id)],
            'severity' => ['required', 'in:mild,moderate,severe'], 'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        $d['created_by'] = $m?->created_by ?? $r->user()->id;
    }
}
