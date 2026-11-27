<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Workflow\Models\Document;
use App\Modules\Workflow\Support\History;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** آرشیو اسناد */
class DocumentController extends ResourceController
{
    protected string $model = Document::class;

    protected array $searchable = ['title', 'number', 'category', 'content'];

    protected array $filters = ['category' => 'category'];

    protected string $orderBy = 'doc_date';

    protected function query(Request $request)
    {
        $q = parent::query($request);
        if (! $request->user()->can('workflow.manage')) {
            $q->where('is_confidential', false);
        }

        return $q;
    }

    protected function rules(Request $r, ?Model $m): array
    {
        return ['title' => ['required', 'string', 'max:250'], 'number' => ['nullable', 'string', 'max:40'], 'category' => ['nullable', 'string', 'max:60'], 'doc_date' => ['nullable', 'date'], 'content' => ['nullable', 'string', 'max:50000'], 'is_confidential' => ['nullable', 'boolean']];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        $m || $d['created_by'] = $r->user()->id;
    }

    protected function afterSave(Model $m, Request $r, bool $created): void
    {
        History::log($created ? 'document_created' : 'document_updated', 'document', $m->id, $m->title);
    }
}
