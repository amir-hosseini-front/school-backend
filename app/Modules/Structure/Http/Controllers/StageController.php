<?php

namespace App\Modules\Structure\Http\Controllers;

use App\Modules\Structure\Models\Stage;
use App\Support\Http\CrudController;
use Illuminate\Database\Eloquent\Model;

class StageController extends CrudController
{
    protected function model(): string
    {
        return Stage::class;
    }

    protected function rules(?Model $record = null): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
