<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffEvaluation;
use App\Support\Audit\AuditLog;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** ارزیابی عملکرد (فقط با مجوز staff.evaluate) */
class StaffEvaluationController extends Controller
{
    public function criteria(): JsonResponse
    {
        return response()->json(StaffEvaluation::CRITERIA);
    }

    public function index(int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);

        return response()->json([
            'data' => StaffEvaluation::where('staff_id', $staff->id)
                ->with(['evaluator:id,name', 'academicYear:id,title'])
                ->orderByDesc('evaluated_on')->orderByDesc('id')->get(),
            'criteria' => StaffEvaluation::CRITERIA,
        ]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);

        $rules = [
            'academic_year_id' => ['nullable', Rule::exists('academic_years', 'id')->where('school_id', SchoolContext::id())],
            'evaluated_on' => ['required', 'date'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'improvements' => ['nullable', 'string', 'max:3000'],
            'scores' => ['required', 'array'],
        ];
        foreach (array_keys(StaffEvaluation::CRITERIA) as $key) {
            $rules["scores.{$key}"] = ['required', 'integer', 'min:1', 'max:5'];
        }

        $data = $request->validate($rules);
        $scores = array_intersect_key($data['scores'], StaffEvaluation::CRITERIA);

        $evaluation = new StaffEvaluation($data + ['staff_id' => $staff->id]);
        $evaluation->scores = $scores;
        $evaluation->overall_score = round(array_sum($scores) / count($scores), 2);
        $evaluation->evaluator_id = Auth::id();
        $evaluation->save();

        AuditLog::note($staff, 'evaluation_added', ['evaluation_id' => $evaluation->id]);

        return response()->json($evaluation->load(['evaluator:id,name', 'academicYear:id,title']), 201);
    }

    public function destroy(int $id, int $evaluationId): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        StaffEvaluation::where('staff_id', $staff->id)->where('id', $evaluationId)->firstOrFail()->delete();
        AuditLog::note($staff, 'evaluation_deleted', ['evaluation_id' => $evaluationId]);

        return response()->json(null, 204);
    }
}
