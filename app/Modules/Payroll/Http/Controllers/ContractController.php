<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payroll\Models\Contract;
use App\Modules\Payroll\Models\ContractItem;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContractController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Contract::query()->with(['items', 'staff:id,first_name,last_name,personnel_code']);

        if ($request->filled('staff_id')) {
            $query->where('staff_id', $request->query('staff_id'));
        }

        return response()->json(['data' => $query->orderByDesc('starts_on')->orderByDesc('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $this->normalize($request->validate($this->rules()));
        $contract = Contract::create($data);
        AuditLog::note($contract, 'created');

        return response()->json($contract->load('items'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $contract = Contract::findOrFail($id);
        $contract->update($this->normalize($request->validate($this->rules())));
        AuditLog::note($contract, 'updated');

        return response()->json($contract->load('items'));
    }

    public function destroy(int $id): JsonResponse
    {
        $contract = Contract::findOrFail($id);
        AuditLog::note($contract, 'deleted');
        $contract->delete();

        return response()->json(null, 204);
    }

    public function addItem(Request $request, int $id): JsonResponse
    {
        $contract = Contract::findOrFail($id);

        $data = $request->validate([
            'type' => ['required', Rule::in(['allowance', 'deduction'])],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:0', 'max:100000000000'],
        ]);

        $contract->items()->create($data);

        return response()->json($contract->load('items'), 201);
    }

    public function deleteItem(int $id, int $itemId): JsonResponse
    {
        $contract = Contract::findOrFail($id);
        ContractItem::where('contract_id', $contract->id)->where('id', $itemId)->firstOrFail()->delete();

        return response()->json($contract->load('items'));
    }

    /** ستون‌های عددی غیرخالی دیتابیس */
    private function normalize(array $data): array
    {
        foreach (['base_salary', 'hourly_rate', 'insurance_percent', 'tax_percent'] as $key) {
            $data[$key] = $data[$key] ?? 0;
        }

        return $data;
    }

    private function rules(): array
    {
        return [
            'staff_id' => ['required', Rule::exists('staff', 'id')->where('school_id', SchoolContext::id())],
            'pay_type' => ['required', Rule::in(['monthly', 'hourly'])],
            'base_salary' => ['required_if:pay_type,monthly', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'hourly_rate' => ['required_if:pay_type,hourly', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'overtime_rate' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'insurance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
