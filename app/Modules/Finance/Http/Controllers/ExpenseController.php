<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Expense;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** هزینه‌های مدرسه (برای گزارش درآمد/هزینه) */
class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Expense::query();

        if ($request->filled('from')) {
            $query->whereDate('spent_on', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('spent_on', '<=', $request->query('to'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where('title', 'like', "%{$term}%");
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('spent_on')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $this->validated($request);
        $data['created_by'] = auth()->id();
        $expense = Expense::create($data);

        return response()->json($expense, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $expense = Expense::findOrFail($id);
        $expense->update($this->validated($request));

        return response()->json($expense->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        Expense::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(Expense::CATEGORIES)],
            'amount' => ['required', 'numeric', 'min:0'],
            'spent_on' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
