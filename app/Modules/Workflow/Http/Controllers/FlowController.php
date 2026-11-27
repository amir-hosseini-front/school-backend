<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Workflow\Models\Flow;
use App\Modules\Workflow\Models\Form;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** فرآیندهای تأیید (مراحل متوالی با نقش یا کاربر مشخص) */
class FlowController extends ResourceController
{
    protected string $model = Flow::class;

    protected array $searchable = ['title'];

    protected string $orderBy = 'title';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'title' => ['required', 'string', 'max:150'], 'is_active' => ['nullable', 'boolean'],
            'steps' => ['required', 'array', 'min:1', 'max:10'], 'steps.*.title' => ['required', 'string', 'max:150'], 'steps.*.approver_type' => ['required', 'in:role,user'],
            'steps.*.approver' => ['required'],
        ];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        foreach ($d['steps'] as $i => &$s) {
            if ($s['approver_type'] === 'user') {
                abort_unless(\App\Models\User::whereKey((int) $s['approver'])->exists(), 422, 'کاربر مرحلهٔ '.($i + 1).' پیدا نشد.');
                $s['approver'] = (int) $s['approver'];
            } else {
                $s['approver'] = (string) $s['approver'];
            }
        }
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(Form::where('flow_id', $m->id)->exists(), 409, 'این فرآیند به فرم متصل است.');
    }
}
