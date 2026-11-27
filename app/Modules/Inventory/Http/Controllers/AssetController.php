<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\Asset;
use App\Modules\Inventory\Models\Handover;
use App\Modules\Inventory\Models\Maintenance;
use App\Modules\Inventory\Support\Depreciation;
use App\Modules\Staff\Models\Staff;
use App\Support\Http\ResourceController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** اموال و دارایی‌ها: ثبت، تحویل و بازگشت، کنارگذاری، استهلاک */
class AssetController extends ResourceController
{
    protected string $model = Asset::class;

    protected array $searchable = ['code', 'name', 'serial_no', 'category'];

    protected array $with = ['location:id,name', 'staff:id,first_name,last_name'];

    protected array $filters = ['status' => 'status', 'category' => 'category', 'location_id' => 'location_id'];

    protected string $orderBy = 'code';

    protected string $direction = 'asc';

    protected function rules(Request $r, ?Model $m): array
    {
        return [
            'code' => ['required', 'string', 'max:40', $this->unique('assets', 'code', $m)], 'name' => ['required', 'string', 'max:150'], 'category' => ['nullable', 'string', 'max:60'],
            'location_id' => ['nullable', 'integer', 'exists:inventory_locations,id'], 'purchase_date' => ['nullable', 'date'], 'purchase_cost' => ['nullable', 'numeric', 'min:0'],
            'supplier' => ['nullable', 'string', 'max:150'], 'serial_no' => ['nullable', 'string', 'max:80'], 'warranty_expires_on' => ['nullable', 'date'],
            'useful_life_years' => ['nullable', 'integer', 'min:1', 'max:60'], 'salvage_value' => ['nullable', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function present(Model $m): mixed
    {
        return $m->toArray() + ['depreciation' => Depreciation::of($m)];
    }

    protected function guardDelete(Model $m): void
    {
        abort_if(Handover::where('asset_id', $m->id)->exists() || Maintenance::where('asset_id', $m->id)->exists(), 409, 'برای این مال سابقهٔ تحویل یا تعمیر ثبت شده است؛ به‌جای حذف، آن را کنار بگذارید.');
    }

    public function handover(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['staff_id' => ['required', 'integer', 'exists:staff,id'], 'condition_note' => ['nullable', 'string', 'max:300']]);

        return DB::transaction(function () use ($id, $d, $request) {
            $a = Asset::lockForUpdate()->findOrFail($id);
            abort_unless(in_array($a->status, ['available', 'assigned'], true), 422, 'این مال در وضعیت «'.$a->status.'» قابل تحویل نیست.');
            if ($a->assigned_staff_id) {
                Handover::where('asset_id', $a->id)->whereNull('returned_at')->update(['returned_at' => now()]);
            }
            Handover::create(['asset_id' => $a->id, 'staff_id' => $d['staff_id'], 'handed_at' => now(), 'condition_note' => $d['condition_note'] ?? null, 'handed_by' => $request->user()->id]);
            $a->update(['assigned_staff_id' => $d['staff_id'], 'status' => 'assigned']);

            return response()->json($this->present($a->fresh($this->with)));
        });
    }

    public function returnAsset(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['condition_note' => ['nullable', 'string', 'max:300']]);

        return DB::transaction(function () use ($id, $d) {
            $a = Asset::lockForUpdate()->findOrFail($id);
            abort_unless($a->assigned_staff_id, 422, 'این مال تحویل کسی نیست.');
            Handover::where('asset_id', $a->id)->whereNull('returned_at')->update(['returned_at' => now(), 'condition_note' => $d['condition_note'] ?? null]);
            $a->update(['assigned_staff_id' => null, 'status' => 'available']);

            return response()->json($this->present($a->fresh($this->with)));
        });
    }

    public function setStatus(Request $request, int $id): JsonResponse
    {
        $d = $request->validate(['status' => ['required', 'in:available,repair,retired,lost'], 'note' => ['nullable', 'string', 'max:300']]);
        $a = Asset::findOrFail($id);
        abort_if($a->assigned_staff_id && in_array($d['status'], ['retired', 'lost'], true), 422, 'ابتدا مال را از تحویل‌گیرنده پس بگیرید.');
        $a->update(['status' => $d['status'], 'notes' => $d['note'] ?? $a->notes]);

        return response()->json($this->present($a->fresh($this->with)));
    }

    public function history(int $id): JsonResponse
    {
        $a = Asset::findOrFail($id);
        $handovers = Handover::with('staff:id,first_name,last_name')->where('asset_id', $a->id)->orderByDesc('id')->get();
        $maint = Maintenance::where('asset_id', $a->id)->orderByDesc('id')->get(['id', 'title', 'status', 'priority', 'cost', 'created_at', 'resolved_on']);

        return response()->json(['asset' => $this->present($a), 'handovers' => $handovers, 'maintenance' => $maint]);
    }

    /** اموال تحویلی به کاربر جاری */
    public function mine(): JsonResponse
    {
        $staff = \App\Modules\Inventory\Support\InventoryAccess::myStaff();
        $rows = $staff ? Asset::with('location:id,name')->where('assigned_staff_id', $staff->id)->orderBy('name')->get() : collect();

        return response()->json(['data' => $rows->map(fn ($a) => $a->toArray())->values()]);
    }

    public function staffOptions(): JsonResponse
    {
        return response()->json(['data' => Staff::where('status', 'active')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->first_name.' '.$s->last_name])]);
    }
}
