<?php

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Models\FoodMenu;
use App\Modules\Services\Models\FoodOrder;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class FoodMenuController extends ResourceController
{
    protected string $model = FoodMenu::class;

    protected array $searchable = ['title', 'items'];

    protected string $orderBy = 'menu_date';

    protected function query(Request $request)
    {
        $q = parent::query($request);
        if ($f = $request->input('from')) {
            $q->whereDate('menu_date', '>=', $f);
        }
        if ($t = $request->input('to')) {
            $q->whereDate('menu_date', '<=', $t);
        }

        return $q;
    }

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'menu_date' => ['required', 'date'], 'title' => ['required', 'string', 'max:150'], 'items' => ['nullable', 'string', 'max:1000'], 'allergens' => ['nullable', 'string', 'max:300'],
            'price' => ['nullable', 'numeric', 'min:0'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:5000'], 'order_deadline' => ['nullable', 'date'], 'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function present(Model $m): mixed
    {
        $a = $m->toArray();
        $a['ordered'] = (int) FoodOrder::where('menu_id', $m->id)->where('status', '!=', 'cancelled')->sum('qty');

        return $a;
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(FoodOrder::where('menu_id', $m->id)->where('status', '!=', 'cancelled')->exists(), 409, 'برای این منو سفارش ثبت شده است؛ آن را غیرفعال کنید.');
    }
}
