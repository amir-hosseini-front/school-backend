<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Workflow\Models\Correspondence;
use App\Modules\Workflow\Support\History;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** نامه‌های ورودی و خروجی با شمارهٔ خودکار؛ نامهٔ محرمانه فقط برای مدیر */
class CorrespondenceController extends ResourceController
{
    protected string $model = Correspondence::class;

    protected array $searchable = ['number', 'subject', 'party', 'body'];

    protected array $filters = ['direction' => 'direction'];

    protected string $orderBy = 'letter_date';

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
        return ['direction' => [$m ? 'nullable' : 'required', 'in:in,out'], 'letter_date' => ['required', 'date'], 'subject' => ['required', 'string', 'max:250'], 'party' => ['nullable', 'string', 'max:150'], 'body' => ['nullable', 'string', 'max:20000'], 'is_confidential' => ['nullable', 'boolean']];
    }

    protected function beforeSave(array &$d, ?Model $m, Request $r): void
    {
        abort_if($m && $m->is_confidential && ! $r->user()->can('workflow.manage'), 403);
        if (! $m) {
            $year = date('Y');
            $count = Correspondence::where('direction', $d['direction'])->whereYear('letter_date', $year)->count() + 1;
            $d['number'] = $d['direction'].'-'.$year.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $d['created_by'] = $r->user()->id;
        } else {
            unset($d['direction']);
        }
    }

    protected function afterSave(Model $m, Request $r, bool $created): void
    {
        History::log($created ? 'letter_created' : 'letter_updated', 'correspondence', $m->id, $m->number.' — '.$m->subject);
    }
}
