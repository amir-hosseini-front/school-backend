<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Modules\Grades\Models\AssessmentType;
use App\Support\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** انواع ارزشیابی (شفاهی، کتبی، عملی، مستمر، پایانی) با ضریب پیش‌فرض */
class AssessmentTypeController extends CrudController
{
    protected array $searchable = ['name'];

    protected function model(): string
    {
        return AssessmentType::class;
    }

    protected function order(Builder $query, bool $all): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(AssessmentType::KINDS)],
            'default_weight' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'period' => ['required', Rule::in(['midterm', 'final'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /** ساخت انواع ارزشیابی پیش‌فرض (فقط اگر هنوز چیزی تعریف نشده باشد) */
    public function defaults(): JsonResponse
    {
        abort_unless(\App\Support\Tenancy\SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        abort_if(AssessmentType::exists(), 422, 'انواع ارزشیابی قبلاً تعریف شده‌اند.');

        foreach ([
            ['شفاهی', 'oral', 1, 'midterm'],
            ['کتبی میان‌ترم', 'written', 2, 'midterm'],
            ['عملی', 'practical', 1, 'midterm'],
            ['فعالیت مستمر', 'continuous', 1, 'midterm'],
            ['آزمون پایانی', 'final', 3, 'final'],
        ] as $i => [$name, $kind, $weight, $period]) {
            AssessmentType::create(['name' => $name, 'kind' => $kind, 'default_weight' => $weight, 'period' => $period, 'sort_order' => $i]);
        }

        return response()->json(['data' => AssessmentType::orderBy('sort_order')->get()], 201);
    }
}
