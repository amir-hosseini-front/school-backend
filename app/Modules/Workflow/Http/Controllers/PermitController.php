<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Workflow\Models\Permit;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** مجوزها و گواهی‌های اداری با تاریخ انقضا */
class PermitController extends ResourceController
{
    protected string $model = Permit::class;

    protected array $searchable = ['title', 'number', 'issuer'];

    protected string $orderBy = 'expires_on';

    protected string $direction = 'asc';

    protected function query(Request $request)
    {
        $q = parent::query($request);
        if ($request->boolean('expiring')) {
            $q->whereNotNull('expires_on')->whereDate('expires_on', '<=', now()->addDays(60)->toDateString());
        }

        return $q;
    }

    protected function rules(Request $r, ?Model $m): array
    {
        return ['title' => ['required', 'string', 'max:200'], 'number' => ['nullable', 'string', 'max:60'], 'issuer' => ['nullable', 'string', 'max:150'], 'issued_on' => ['nullable', 'date'], 'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'], 'notes' => ['nullable', 'string', 'max:500']];
    }

    protected function present(Model $m): mixed
    {
        $days = $m->expires_on ? (int) now()->startOfDay()->diffInDays($m->expires_on->startOfDay(), false) : null;

        return $m->toArray() + ['days_left' => $days];
    }
}
