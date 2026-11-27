<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\BehaviorPlan;
use App\Modules\Behavior\Models\CounselingCase;
use App\Modules\Behavior\Models\CounselingReferral;
use App\Modules\Behavior\Models\CounselingSession;
use App\Modules\Behavior\Models\SupportAction;
use App\Modules\Behavior\Support\BehaviorAccess;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** پرونده‌های مشاوره، جلسات و ارجاع‌ها (محرمانه) */
class CaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CounselingCase::with(['student:id,first_name,last_name,student_code'])
            ->withCount(['sessions', 'referrals']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }
        if ($term = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%"));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function show(int $id): JsonResponse
    {
        $case = CounselingCase::with([
            'student:id,first_name,last_name,student_code,current_classroom_id',
            'sessions',
            'referrals',
            'plans.goals',
        ])->findOrFail($id);

        $actions = SupportAction::where('student_id', $case->student_id)
            ->orderByDesc('performed_on')->limit(50)->get();

        return response()->json([
            'case' => $case,
            'support_actions' => $actions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'title' => ['required', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'max:3000'],
            'counselor_id' => ['nullable', 'integer', 'exists:staff,id'],
            'opened_on' => ['required', 'date'],
            'status' => ['nullable', Rule::in(['open', 'monitoring', 'closed'])],
        ]);

        $case = new CounselingCase($data);
        $case->counselor_id ??= BehaviorAccess::staffId();
        $case->created_by = auth()->id();
        $case->save();

        return response()->json($case->load('student:id,first_name,last_name'), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $case = CounselingCase::findOrFail($id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'max:3000'],
            'counselor_id' => ['nullable', 'integer', 'exists:staff,id'],
            'status' => ['nullable', Rule::in(['open', 'monitoring', 'closed'])],
            'summary' => ['nullable', 'string', 'max:5000'],
            'closed_on' => ['nullable', 'date'],
        ]);

        if (($data['status'] ?? null) === 'closed' && empty($data['closed_on'])) {
            $data['closed_on'] = now()->toDateString();
        }

        $case->update($data);

        return response()->json($case->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        CounselingCase::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** ثبت جلسه مشاوره (یادداشت محرمانه) */
    public function storeSession(Request $request, int $caseId): JsonResponse
    {
        $case = CounselingCase::findOrFail($caseId);
        $data = $request->validate([
            'session_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:300'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'result' => ['nullable', 'string', 'max:5000'],
            'follow_up_on' => ['nullable', 'date'],
        ]);

        $session = new CounselingSession($data);
        $session->case_id = $case->id;
        $session->counselor_id = BehaviorAccess::staffId();
        $session->save();

        if ($case->status === 'closed') {
            $case->update(['status' => 'open', 'closed_on' => null]);
        }

        return response()->json($session, 201);
    }

    /** ارجاع دانش‌آموز به مشاور یا مسئول دیگر */
    public function storeReferral(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'case_id' => ['nullable', 'integer', 'exists:counseling_cases,id'],
            'to_staff_id' => ['nullable', 'integer', 'exists:staff,id'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $referral = new CounselingReferral($data);
        $referral->from_staff_id = BehaviorAccess::staffId();
        $referral->referred_at = now();
        $referral->status = 'pending';
        $referral->save();

        return response()->json($referral, 201);
    }

    public function updateReferral(Request $request, int $id): JsonResponse
    {
        $referral = CounselingReferral::findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'accepted', 'done', 'canceled'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['status'] === 'accepted') {
            $data['accepted_at'] = now();
        }

        $referral->update($data);

        return response()->json($referral->fresh());
    }
}
