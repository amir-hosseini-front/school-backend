<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\FeePlan;
use App\Modules\Finance\Models\FeePlanItem;
use App\Modules\Finance\Models\StudentFee;
use App\Modules\Finance\Support\Billing;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** تعرفه‌های شهریه و نمونه‌سازی برای دانش‌آموزان */
class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = FeePlan::with(['items', 'grade:id,name', 'classroom:id,name']);

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where('title', 'like', "%{$term}%");
        }

        $plans = $query->orderByDesc('id')->get()->map(function (FeePlan $p) {
            $total = (float) $p->items->sum('amount');

            return [
                'id' => $p->id,
                'title' => $p->title,
                'academic_year_id' => $p->academic_year_id,
                'grade' => $p->grade?->only(['id', 'name']),
                'classroom' => $p->classroom?->only(['id', 'name']),
                'description' => $p->description,
                'installment_count' => $p->installment_count,
                'first_due_date' => $p->first_due_date?->format('Y-m-d'),
                'is_active' => (bool) $p->is_active,
                'total' => $total,
                'items' => $p->items->map(fn (FeePlanItem $i) => [
                    'id' => $i->id, 'title' => $i->title, 'kind' => $i->kind, 'amount' => (float) $i->amount,
                ])->values(),
                'assigned' => StudentFee::where('plan_id', $p->id)->count(),
            ];
        });

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $data = $this->validated($request);

        $plan = DB::transaction(function () use ($data) {
            $plan = new FeePlan($data['plan']);
            $plan->created_by = Auth::id();
            $plan->save();
            $this->syncItems($plan, $data['items']);

            return $plan;
        });

        return response()->json($this->payload($plan->fresh('items')), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $plan = FeePlan::findOrFail($id);
        $data = $this->validated($request);

        DB::transaction(function () use ($plan, $data) {
            $plan->update($data['plan']);
            $this->syncItems($plan, $data['items']);
        });

        return response()->json($this->payload($plan->fresh('items')));
    }

    public function destroy(int $id): JsonResponse
    {
        $plan = FeePlan::findOrFail($id);
        $assigned = StudentFee::where('plan_id', $plan->id)->exists();
        if ($assigned) {
            abort(409, 'برای این تعرفه شهریه صادر شده است؛ ابتدا آن‌ها را حذف یا لغو کنید.');
        }

        $plan->delete();

        return response()->json(null, 204);
    }

    /** نمونه‌سازی شهریه برای یک کلاس، پایه یا فهرست دانش‌آموزان */
    public function assign(Request $request, int $id): JsonResponse
    {
        $plan = FeePlan::with('items')->findOrFail($id);
        abort_if($plan->items->isEmpty(), 422, 'این تعرفه هیچ قلمی ندارد.');

        $data = $request->validate([
            'type' => ['required', Rule::in(['all', 'grade', 'classroom', 'students'])],
            'grade_id' => ['required_if:type,grade', 'nullable', 'integer'],
            'classroom_id' => ['required_if:type,classroom', 'nullable', 'integer'],
            'student_ids' => ['required_if:type,students', 'nullable', 'array'],
            'student_ids.*' => ['integer'],
        ]);

        $students = match ($data['type']) {
            'classroom' => Student::inClassroom((int) $data['classroom_id'])->where('status', 'active')->get(),
            'grade' => Student::where('current_grade_id', (int) $data['grade_id'])->where('status', 'active')->get(),
            'students' => Student::whereIn('id', $data['student_ids'] ?? [])->where('status', 'active')->get(),
            default => Student::where('status', 'active')->get(),
        };

        $result = Billing::assignPlan($plan, $students->pluck('id')->all());

        return response()->json($result + ['students' => $students->count()]);
    }

    // ---------- ابزارها ----------

    /** @return array{plan: array, items: array} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', SchoolContext::id())],
            'title' => ['required', 'string', 'max:200'],
            'grade_id' => ['nullable', 'integer', Rule::exists('grades', 'id')->where('school_id', SchoolContext::id())],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', SchoolContext::id())],
            'description' => ['nullable', 'string', 'max:2000'],
            'installment_count' => ['nullable', 'integer', 'min:1', 'max:24'],
            'first_due_date' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.title' => ['required', 'string', 'max:200'],
            'items.*.kind' => ['nullable', Rule::in(FeePlanItem::KINDS)],
            'items.*.amount' => ['required', 'numeric', 'min:0'],
        ]);

        $items = $data['items'];
        unset($data['items']);

        return ['plan' => $data, 'items' => $items];
    }

    private function syncItems(FeePlan $plan, array $items): void
    {
        $plan->items()->delete();

        foreach (array_values($items) as $i => $row) {
            FeePlanItem::create([
                'school_id' => $plan->school_id,
                'plan_id' => $plan->id,
                'title' => $row['title'],
                'kind' => $row['kind'] ?? 'tuition',
                'amount' => round((float) $row['amount']),
                'sort_order' => $i,
            ]);
        }
    }

    private function payload(FeePlan $p): array
    {
        return [
            'id' => $p->id,
            'title' => $p->title,
            'academic_year_id' => $p->academic_year_id,
            'installment_count' => $p->installment_count,
            'first_due_date' => $p->first_due_date?->format('Y-m-d'),
            'is_active' => (bool) $p->is_active,
            'total' => (float) $p->items->sum('amount'),
            'items' => $p->items->map(fn (FeePlanItem $i) => [
                'id' => $i->id, 'title' => $i->title, 'kind' => $i->kind, 'amount' => (float) $i->amount,
            ])->values(),
        ];
    }
}
