<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Modules\Grades\Models\PromotionRule;
use App\Support\Http\CrudController;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** قوانین ارتقا، قبولی و فارغ‌التحصیلی هر مقطع */
class PromotionRuleController extends CrudController
{
    protected array $searchable = ['note'];
    protected array $with = ['stage:id,name'];

    protected function model(): string
    {
        return PromotionRule::class;
    }

    protected function rules(?Model $record = null): array
    {
        $school = SchoolContext::id();

        return [
            'stage_id' => [
                'required',
                Rule::exists('stages', 'id')->where('school_id', $school),
                Rule::unique('promotion_rules', 'stage_id')->where('school_id', $school)->ignore($record?->id),
            ],
            'min_year_average' => ['required', 'numeric', 'min:0', 'max:1000'],
            'max_failed_subjects' => ['required', 'integer', 'min:0', 'max:50'],
            'min_attendance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
