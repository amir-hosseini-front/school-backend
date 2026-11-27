<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Workflow\Models\Flow;
use App\Modules\Workflow\Models\Form;
use App\Modules\Workflow\Models\Submission;
use App\Modules\Workflow\Support\History;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** فرم‌ها (طراحی فیلدها) */
class FormController extends ResourceController
{
    protected string $model = Form::class;

    protected array $searchable = ['title'];

    protected array $with = ['flow:id,title'];

    protected string $orderBy = 'title';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'title' => ['required', 'string', 'max:150'], 'kind' => ['required', 'in:general,leave'], 'description' => ['nullable', 'string', 'max:1000'],
            'flow_id' => ['nullable', 'integer', 'exists:wf_flows,id'], 'is_active' => ['nullable', 'boolean'],
            'fields' => ['required', 'array', 'min:1', 'max:40'], 'fields.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'], 'fields.*.label' => ['required', 'string', 'max:100'],
            'fields.*.type' => ['required', 'in:text,textarea,number,date,select,checkbox'], 'fields.*.required' => ['nullable', 'boolean'], 'fields.*.options' => ['nullable', 'array', 'max:30'], 'fields.*.options.*' => ['string', 'max:60'],
        ];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        $keys = array_column($d['fields'], 'key');
        abort_if(count($keys) !== count(array_unique($keys)), 422, 'شناسهٔ فیلدها نباید تکراری باشد.');
        if (($d['kind'] ?? '') === 'leave') {
            abort_if(array_diff(['starts_on', 'ends_on'], $keys), 422, 'فرم مرخصی باید فیلدهای starts_on و ends_on (نوع تاریخ) را داشته باشد.');
        }
    }

    protected function afterSave(Model $m, Request $r, bool $created): void
    {
        History::log($created ? 'form_created' : 'form_updated', 'form', $m->id, $m->title);
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(Submission::where('form_id', $m->id)->exists(), 409, 'برای این فرم درخواست ثبت شده است؛ آن را غیرفعال کنید.');
    }

    /** فرم‌های قابل‌استفاده برای ثبت درخواست (همهٔ کاربران) */
    public function available(): JsonResponse
    {
        return response()->json(['data' => Form::with('flow:id,title,steps')->where('is_active', true)->whereNotNull('flow_id')->orderBy('title')->get()->map(fn ($f) => $f->only(['id', 'title', 'kind', 'description', 'fields']) + ['steps' => collect($f->flow?->steps)->pluck('title')])]);
    }
}
