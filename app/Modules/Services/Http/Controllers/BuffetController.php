<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\BuffetItem;
use App\Modules\Services\Models\BuffetOrder;
use App\Modules\Services\Support\Allergy;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BuffetController extends ResourceController
{
    protected string $model = BuffetItem::class;

    protected array $searchable = ['name'];

    protected string $orderBy = 'name';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'allergens' => ['nullable', 'string', 'max:300'], 'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'], 'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(BuffetOrder::where('item_id', $m->id)->exists(), 409, 'برای این کالا سفارش ثبت شده است؛ آن را غیرفعال کنید.');
    }

    /** ثبت سفارش بوفه با کم‌شدن موجودی؛ مشترک با پنل اولیا */
    public static function place(int $itemId, int $studentId, int $qty, ?int $byUser): BuffetOrder
    {
        return DB::transaction(function () use ($itemId, $studentId, $qty, $byUser) {
            $item = BuffetItem::lockForUpdate()->findOrFail($itemId);
            abort_unless($item->is_active, 422, 'این کالا فعال نیست.');
            $conf = Allergy::conflicts($studentId, $item->allergens);
            abort_if($conf, 422, 'هشدار حساسیت: این کالا حاوی «'.implode('، ', $conf).'» است.');
            abort_if($item->stock < $qty, 422, 'موجودی کافی نیست (موجودی: '.$item->stock.').');
            $item->decrement('stock', $qty);

            return BuffetOrder::create(['item_id' => $item->id, 'student_id' => $studentId, 'qty' => $qty, 'amount' => $item->price * $qty, 'status' => 'ordered', 'ordered_by' => $byUser]);
        });
    }

    public function orders(Request $request): JsonResponse
    {
        $q = BuffetOrder::with(['item:id,name', 'student:id,first_name,last_name,student_code'])->orderByDesc('id');
        foreach (['student_id', 'status', 'item_id'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->input($k));
            }
        }

        return response()->json($q->paginate(min(200, max(5, (int) $request->input('per_page', 50)))));
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $d = $request->validate(['item_id' => ['required', 'integer', 'exists:buffet_items,id'], 'student_id' => ['required', 'integer', 'exists:students,id'], 'qty' => ['nullable', 'integer', 'min:1', 'max:20']]);

        return response()->json(self::place($d['item_id'], $d['student_id'], $d['qty'] ?? 1, $request->user()->id), 201);
    }

    public function updateOrder(Request $request, int $id): JsonResponse
    {
        $o = BuffetOrder::findOrFail($id);
        $d = $request->validate(['status' => ['nullable', 'in:ordered,delivered,cancelled'], 'is_paid' => ['nullable', 'boolean']]);
        DB::transaction(function () use ($o, $d) {
            if (($d['status'] ?? null) === 'cancelled' && $o->status !== 'cancelled') {
                BuffetItem::whereKey($o->item_id)->increment('stock', $o->qty); // برگشت به موجودی
            }
            $o->update($d);
        });

        return response()->json($o->fresh());
    }
}
