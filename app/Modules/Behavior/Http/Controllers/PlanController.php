<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\BehaviorPlan;
use App\Modules\Behavior\Models\BehaviorPlanGoal;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** برنامه‌های اصلاح رفتار و هدف‌های فردی */
class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = BehaviorPlan::with(['goals', 'student:id,first_name,last_name,student_code']);

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return response()->json(['data' => $query->orderByDesc('id')->limit(200)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'case_id' => ['nullable', 'integer', 'exists:counseling_cases,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'start_on' => ['required', 'date'],
            'end_on' => ['nullable', 'date', 'after_or_equal:start_on'],
            'visible_to_guardian' => ['nullable', 'boolean'],
            'goals' => ['nullable', 'array'],
            'goals.*.title' => ['required_with:goals', 'string', 'max:200'],
            'goals.*.due_on' => ['nullable', 'date'],
        ]);

        $plan = DB::transaction(function () use ($data) {
            $goals = $data['goals'] ?? [];
            unset($data['goals']);

            $plan = new BehaviorPlan($data);
            $plan->created_by = auth()->id();
            $plan->save();

            foreach ($goals as $g) {
                BehaviorPlanGoal::create([
                    'school_id' => $plan->school_id,
                    'plan_id' => $plan->id,
                    'title' => $g['title'],
                    'due_on' => $g['due_on'] ?? null,
                ]);
            }

            return $plan;
        });

        return response()->json($plan->load('goals'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $plan = BehaviorPlan::findOrFail($id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'end_on' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(['active', 'completed', 'canceled'])],
            'visible_to_guardian' => ['nullable', 'boolean'],
        ]);

        $plan->update($data);

        return response()->json($plan->fresh('goals'));
    }

    public function destroy(int $id): JsonResponse
    {
        BehaviorPlan::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    public function storeGoal(Request $request, int $planId): JsonResponse
    {
        $plan = BehaviorPlan::findOrFail($planId);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'due_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $goal = BehaviorPlanGoal::create($data + ['school_id' => $plan->school_id, 'plan_id' => $plan->id]);

        return response()->json($goal, 201);
    }

    public function updateGoal(Request $request, int $id): JsonResponse
    {
        $goal = BehaviorPlanGoal::findOrFail($id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'achieved', 'canceled'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        if (isset($data['progress'])) {
            $goal->progress = $data['progress'];
            if ($data['progress'] >= 100) {
                $goal->status = 'achieved';
            } elseif ($data['progress'] > 0) {
                $goal->status = 'in_progress';
            }
        }
        if (! empty($data['status'])) {
            $goal->status = $data['status'];
        }

        $goal->save();

        return response()->json($goal->fresh());
    }

    public function destroyGoal(int $id): JsonResponse
    {
        BehaviorPlanGoal::findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
