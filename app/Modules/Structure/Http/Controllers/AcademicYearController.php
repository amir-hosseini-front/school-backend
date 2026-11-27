<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\AcademicYear;
use App\Support\Http\CrudController;
use Illuminate\Database\Eloquent\Model;

class AcademicYearController extends CrudController
{
    protected array $searchable = ['title'];

    protected function model(): string
    {
        return AcademicYear::class;
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'is_current' => ['boolean'],
        ];
    }

    protected function saved(Model $record, array $data): void
    {
        // فقط یک سال تحصیلی در هر مدرسه «جاری» باشد
        if ($record->is_current) {
            AcademicYear::where('id', '!=', $record->id)->update(['is_current' => false]);
        }
    }
}
