<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Asset;
use App\Modules\Inventory\Models\Maintenance;
use App\Modules\Inventory\Support\InventoryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** درخواست تعمیر: هر کارمند می‌تواند ثبت کند؛ پیگیری و هزینه با مدیر انبار */
class MaintenanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Maintenance::with(['asset:id,code,name', 'requester:id,name'])->orderByDesc('id');
        if (! InventoryAccess::canSeeAll()) {
            $q->where('requested_by', $request->user()->id);
        }
        foreach (['status', 'priority', 'asset_id'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->input($k));
            }
        }

        return response()->json($q->paginate(min(100, max(5, (int) $request->input('per_page', 20)))));
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate(['asset_id' => ['nullable', 'integer', 'exists:assets,id'], 'title' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:2000'], 'priority' => ['nullable', 'in:low,normal,high,urgent']]);
        $m = Maintenance::create($d + ['requested_by' => $request->user()->id, 'status' => 'open', 'priority' => $d['priority'] ?? 'normal']);

        return response()->json($m->load('asset:id,code,name'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $m = Maintenance::findOrFail($id);
        $d = $request->validate(['status' => ['required', 'in:open,in_progress,done,cancelled'], 'cost' => ['nullable', 'numeric', 'min:0'], 'resolution_note' => ['nullable', 'string', 'max:500'], 'priority' => ['nullable', 'in:low,normal,high,urgent']]);
        $m->update($d + ['resolved_on' => in_array($d['status'], ['done', 'cancelled'], true) ? now()->toDateString() : null]);

        // وضعیت مال با پیشرفت تعمیر هماهنگ می‌شود
        if ($m->asset_id) {
            $asset = Asset::find($m->asset_id);
            if ($asset && ! in_array($asset->status, ['retired', 'lost'], true)) {
                $asset->update(['status' => $d['status'] === 'in_progress' ? 'repair' : ($asset->assigned_staff_id ? 'assigned' : 'available')]);
            }
        }

        return response()->json($m->fresh(['asset:id,code,name', 'requester:id,name']));
    }

    /** لغو درخواست توسط خود درخواست‌دهنده (فقط وقتی هنوز باز است) */
    public function cancel(Request $request, int $id): JsonResponse
    {
        $m = Maintenance::findOrFail($id);
        abort_unless($m->requested_by === $request->user()->id || InventoryAccess::isManager(), 403);
        abort_unless($m->status === 'open', 422, 'فقط درخواست‌های باز قابل لغو است.');
        $m->update(['status' => 'cancelled', 'resolved_on' => now()->toDateString()]);

        return response()->json($m->fresh());
    }
}
