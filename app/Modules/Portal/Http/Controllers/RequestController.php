<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Models\PortalRequest;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\PortalData;
use App\Modules\Portal\Support\PortalNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** درخواست‌های والدین: گواهی، مرخصی و ملاقات + گردش تأیید مدیر/معاون */
class RequestController extends Controller
{
    /** درخواست‌های خودم (ولی/دانش‌آموز) */
    public function index(Request $request): JsonResponse
    {
        $ids = PortalAccess::accessible()->pluck('id')->all();
        $query = PortalRequest::with('student:id,first_name,last_name,student_code')
            ->whereIn('student_id', $ids ?: [0]);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        return response()->json($query->orderByDesc('id')->limit(200)->get());
    }

    /** همه درخواست‌ها برای مدیر/معاون */
    public function all(Request $request): JsonResponse
    {
        $query = PortalRequest::with([
            'student:id,first_name,last_name,student_code,current_classroom_id',
        ]);

        foreach (['status', 'type', 'student_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->query($f));
            }
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(PortalRequest::TYPES)],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:3000'],
            'from_date' => ['required_if:type,leave', 'nullable', 'date'],
            'to_date' => ['required_if:type,leave', 'nullable', 'date', 'after_or_equal:from_date'],
            'preferred_at' => ['required_if:type,meeting', 'nullable', 'date'],
        ]);

        $student = PortalAccess::requireStudent((int) $data['student_id']);

        $row = new PortalRequest();
        $row->fill($data);
        $row->student_id = $student->id;
        $row->school_id = $student->school_id;
        $row->guardian_id = PortalAccess::guardian()?->id;
        $row->status = 'pending';
        $row->created_by = Auth::id();
        $row->save();

        return response()->json($row->load('student:id,first_name,last_name,student_code'), 201);
    }

    public function cancel(int $id): JsonResponse
    {
        $row = PortalRequest::findOrFail($id);
        $student = $row->student;
        abort_unless($student && PortalAccess::canAccess($student), 403);
        abort_unless($row->status === 'pending', 422, 'فقط درخواست‌های در انتظار قابل لغو هستند.');

        $row->update(['status' => 'canceled']);

        return response()->json(['id' => $row->id, 'status' => $row->status]);
    }

    public function decide(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $row = PortalRequest::with('student')->findOrFail($id);
        abort_unless(in_array($row->status, ['pending'], true), 422, 'این درخواست قبلاً بررسی شده است.');

        $row->update([
            'status' => $data['decision'],
            'decision_note' => $data['note'] ?? null,
            'decided_by' => Auth::id(),
            'decided_at' => now(),
        ]);

        if ($row->student) {
            PortalNotifier::requestDecided($row->fresh(), $row->student);
        }

        return response()->json($row->fresh()->load('student:id,first_name,last_name,student_code'));
    }

    public function summary(): JsonResponse
    {
        return response()->json([
            'pending' => PortalRequest::where('status', 'pending')->count(),
            'approved' => PortalRequest::where('status', 'approved')->count(),
            'rejected' => PortalRequest::where('status', 'rejected')->count(),
            'students' => PortalData::studentsPayload(PortalAccess::accessible()),
        ]);
    }
}
