<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Purchase;
use App\Modules\Inventory\Models\PurchaseItem;
use App\Modules\Inventory\Support\InventoryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** درخواست خرید: ثبت → تأیید/رد مدیر → سفارش → دریافت (ورود خودکار به انبار) */
class PurchaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Purchase::with(['items', 'requester:id,name'])->orderByDesc('id');
        if (! InventoryAccess::canSeeAll()) {
            $q->where('requested_by', $request->user()->id);
        }
        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }

        return response()->json($q->paginate(min(100, max(5, (int) $request->input('per_page', 20)))));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'reason' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'], 'items.*.description' => ['required', 'string', 'max:200'], 'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'], 'items.*.stock_item_id' => ['nullable', 'integer', 'exists:stock_items,id'],
        ]);

        $p = DB::transaction(function () use ($d, $request) {
            $total = collect($d['items'])->sum(fn ($i) => $i['qty'] * ($i['unit_cost'] ?? 0));
            $p = Purchase::create(['title' => $d['title'], 'reason' => $d['reason'] ?? null, 'status' => 'pending', 'requested_by' => $request->user()->id, 'total_estimate' => $total]);
            foreach ($d['items'] as $i) {
                PurchaseItem::create(['request_id' => $p->id, 'description' => $i['description'], 'qty' => $i['qty'], 'unit_cost' => $i['unit_cost'] ?? 0, 'stock_item_id' => $i['stock_item_id'] ?? null]);
            }

            return $p;
        });

        return response()->json($p->load('items'), 201);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:300']]);
        $p = Purchase::findOrFail($id);
        abort_unless($p->status === 'pending', 422, 'این درخواست قبلاً تعیین تکلیف شده است.');
        $p->update(['status' => $d['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'decision_note' => $d['note'] ?? null]);

        return response()->json($p->fresh('items'));
    }

    public function order(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['supplier' => ['nullable', 'string', 'max:150']]);
        $p = Purchase::findOrFail($id);
        abort_unless($p->status === 'approved', 422, 'فقط درخواست تأییدشده سفارش داده می‌شود.');
        $p->update(['status' => 'ordered', 'ordered_at' => now(), 'supplier' => $d['supplier'] ?? null]);

        return response()->json($p->fresh('items'));
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $p = Purchase::lockForUpdate()->with('items')->findOrFail($id);
            abort_unless($p->status === 'ordered', 422, 'فقط سفارش‌داده‌شده دریافت می‌شود.');
            foreach ($p->items as $i) {
                if ($i->stock_item_id) {
                    StockController::move($i->stock_item_id, 'in', (float) $i->qty, (float) $i->unit_cost ?: null, 'دریافت خرید: '.$p->title, $request->user()->id);
                }
            }
            $p->update(['status' => 'received', 'received_at' => now()]);

            return response()->json($p->fresh('items'));
        });
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $p = Purchase::findOrFail($id);
        abort_unless($p->requested_by === $request->user()->id || InventoryAccess::isManager(), 403);
        abort_unless($p->status === 'pending', 422, 'فقط درخواست در انتظار قابل لغو است.');
        $p->delete();

        return response()->json(null, 204);
    }
}
