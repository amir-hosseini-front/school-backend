<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\SupportAction;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** اقدامات حمایتی و آموزشی برای دانش‌آموز */
class SupportActionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = SupportAction::query();

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($request->filled('case_id')) {
            $query->where('case_id', $request->query('case_id'));
        }
        if ($request->filled('kind')) {
            $query->where('kind', $request->query('kind'));
        }

        return response()->json(['data' => $query->orderByDesc('performed_on')->limit(200)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'case_id' => ['nullable', 'integer', 'exists:counseling_cases,id'],
            'kind' => ['required', Rule::in(SupportAction::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'performed_on' => ['required', 'date'],
            'result' => ['nullable', 'string', 'max:3000'],
        ]);

        $action = new SupportAction($data);
        $action->created_by = auth()->id();
        $action->save();

        return response()->json($action, 201);
    }

    public function destroy(int $id): JsonResponse
    {
        SupportAction::findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
