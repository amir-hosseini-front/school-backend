<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** کالاهای مصرفی: موجودی، حداقل موجودی و گردش (ورود/خروج/شمارش) */
class StockController extends ResourceController
{
    protected string $model = StockItem::class;

    protected array $searchable = ['name', 'sku'];

    protected array $with = ['location:id,name'];

    protected string $orderBy = 'name';

    protected string $direction = 'asc';

    protected function query(Request $request)
    {
        $q = parent::query($request);
        if ($request->boolean('low')) {
            $q->whereColumn('quantity', '<=', 'min_stock')->where('min_stock', '>', 0);
        }

        return $q;
    }

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'name' => ['required', 'string', 'max:150'], 'sku' => ['nullable', 'string', 'max:40'], 'unit' => ['required', 'string', 'max:20'], 'min_stock' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'], 'location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'], 'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function present(Model $m): mixed
    {
        return $m->toArray() + ['low' => $m->min_stock > 0 && $m->quantity <= $m->min_stock, 'value' => round($m->quantity * $m->unit_cost)];
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(StockMovement::where('item_id', $m->id)->exists(), 409, 'برای این کالا گردش ثبت شده است؛ آن را غیرفعال کنید.');
    }

    /** ثبت گردش: in/out مقدار، adjust = موجودی شمارش‌شدهٔ جدید */
    public static function move(int $itemId, string $type, float $qty, ?float $unitCost, ?string $reason, ?int $userId): StockMovement
    {
        return DB::transaction(function () use ($itemId, $type, $qty, $unitCost, $reason, $userId) {
            $item = StockItem::lockForUpdate()->findOrFail($itemId);
            $current = (float) $item->quantity;
            $new = match ($type) { 'in' => $current + $qty, 'out' => $current - $qty, default => $qty };
            abort_if($new < 0, 422, 'موجودی کافی نیست (موجودی فعلی: '.$current.' '.$item->unit.').');
            $delta = $new - $current;
            $item->update(['quantity' => $new] + ($type === 'in' && $unitCost ? ['unit_cost' => $unitCost] : []));

            return StockMovement::create(['item_id' => $item->id, 'type' => $type, 'qty' => abs($type === 'adjust' ? $delta : $qty), 'unit_cost' => $unitCost ?? $item->unit_cost, 'balance_after' => $new, 'reason' => $reason, 'user_id' => $userId]);
        });
    }

    public function movements(Request $request): JsonResponse
    {
        $q = StockMovement::with(['item:id,name,unit', 'user:id,name'])->orderByDesc('id');
        if ($request->filled('item_id')) {
            $q->where('item_id', $request->input('item_id'));
        }

        return response()->json($q->paginate(min(100, max(5, (int) $request->input('per_page', 30)))));
    }

    public function storeMovement(Request $request): JsonResponse
    {
        $d = $request->validate(['item_id' => ['required', 'integer', 'exists:stock_items,id'], 'type' => ['required', 'in:in,out,adjust'], 'qty' => ['required', 'numeric', 'min:0'], 'unit_cost' => ['nullable', 'numeric', 'min:0'], 'reason' => ['nullable', 'string', 'max:200']]);
        abort_if($d['type'] !== 'adjust' && $d['qty'] <= 0, 422, 'مقدار باید بیشتر از صفر باشد.');

        return response()->json(self::move($d['item_id'], $d['type'], (float) $d['qty'], isset($d['unit_cost']) ? (float) $d['unit_cost'] : null, $d['reason'] ?? null, $request->user()->id), 201);
    }
}
