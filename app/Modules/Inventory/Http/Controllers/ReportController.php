<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Asset;
use App\Modules\Inventory\Models\Maintenance;
use App\Modules\Inventory\Models\Purchase;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Support\Depreciation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /** خلاصهٔ اموال، استهلاک، هزینهٔ تعمیر و موجودی انبار */
    public function summary(): JsonResponse
    {
        $assets = Asset::with('location:id,name')->get();
        $dep = $assets->map(fn ($a) => ['asset' => $a, 'dep' => Depreciation::of($a)]);

        $byStatus = $assets->groupBy('status')->map->count();
        $byCategory = $assets->groupBy(fn ($a) => $a->category ?: 'بدون دسته')->map(fn ($g) => ['count' => $g->count(), 'cost' => $g->sum('purchase_cost')]);
        $warranty = $assets->filter(fn ($a) => $a->warranty_expires_on && $a->warranty_expires_on->between(now(), now()->addDays(60)))->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'warranty_expires_on' => $a->warranty_expires_on->toDateString()])->values();

        $maint = Maintenance::select('asset_id', DB::raw('COUNT(*) as n'), DB::raw('SUM(cost) as cost'))->whereNotNull('asset_id')->groupBy('asset_id')->orderByDesc('cost')->limit(10)->get()
            ->map(fn ($m) => ['asset' => optional($assets->firstWhere('id', $m->asset_id))->only(['id', 'code', 'name']), 'count' => (int) $m->n, 'cost' => (float) $m->cost]);

        $stock = StockItem::where('is_active', true)->get();

        return response()->json([
            'assets' => ['count' => $assets->count(), 'by_status' => $byStatus, 'by_category' => $byCategory, 'total_cost' => $assets->sum('purchase_cost'), 'book_value' => $dep->sum(fn ($x) => $x['dep']['book_value']), 'accumulated_depreciation' => $dep->sum(fn ($x) => $x['dep']['accumulated']), 'warranty_soon' => $warranty],
            'maintenance' => ['open' => Maintenance::whereIn('status', ['open', 'in_progress'])->count(), 'total_cost' => (float) Maintenance::sum('cost'), 'top_assets' => $maint],
            'stock' => ['items' => $stock->count(), 'value' => round($stock->sum(fn ($i) => $i->quantity * $i->unit_cost)), 'low' => $stock->filter(fn ($i) => $i->min_stock > 0 && $i->quantity <= $i->min_stock)->map(fn ($i) => $i->only(['id', 'name', 'quantity', 'min_stock', 'unit']))->values()],
            'purchases' => ['pending' => Purchase::where('status', 'pending')->count(), 'approved_value' => (float) Purchase::whereIn('status', ['approved', 'ordered', 'received'])->sum('total_estimate')],
        ]);
    }
}
