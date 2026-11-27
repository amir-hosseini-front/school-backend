<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\TransportRoute;
use App\Modules\Services\Support\Fees;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** ثبت‌نام دانش‌آموز در سرویس (ظرفیت خودرو، یک مسیر فعال برای هر دانش‌آموز، ثبت هزینه در شهریه) */
class AssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Assignment::with(['student:id,first_name,last_name,student_code', 'route:id,name', 'stop:id,name'])->orderByDesc('id');
        foreach (['route_id', 'status', 'student_id'] as $k) {
            if ($request->filled($k)) {
                $q->where($k, $request->input($k));
            }
        }
        $page = $q->paginate(min(100, max(5, (int) $request->input('per_page', 20))));

        return response()->json($page);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'], 'route_id' => ['required', 'integer', 'exists:transport_routes,id'],
            'stop_id' => ['nullable', 'integer', 'exists:transport_stops,id'], 'started_on' => ['nullable', 'date'],
            'fee_amount' => ['nullable', 'numeric', 'min:0'], 'charge_fee' => ['nullable', 'boolean'],
        ]);
        $route = TransportRoute::with('vehicle')->findOrFail($d['route_id']);
        abort_unless($route->is_active, 422, 'این مسیر غیرفعال است.');
        abort_if(Assignment::where('student_id', $d['student_id'])->where('status', 'active')->exists(), 422, 'این دانش‌آموز هم‌اکنون در یک مسیر فعال است؛ ابتدا آن را پایان دهید.');
        if (! empty($d['stop_id'])) {
            abort_unless($route->stops()->whereKey($d['stop_id'])->exists(), 422, 'ایستگاه متعلق به این مسیر نیست.');
        }
        if ($route->vehicle) {
            $used = Assignment::where('route_id', $route->id)->where('status', 'active')->count();
            abort_if($used >= $route->vehicle->capacity, 422, 'ظرفیت خودروی این مسیر ('.$route->vehicle->capacity.' نفر) پر است.');
        }

        $fee = isset($d['fee_amount']) ? (float) $d['fee_amount'] : (float) $route->fee_amount;
        $a = DB::transaction(function () use ($d, $route, $fee) {
            $feeId = ($d['charge_fee'] ?? true) ? Fees::charge((int) $d['student_id'], 'سرویس مدرسه — '.$route->name, $fee, (int) $route->installments) : null;

            return Assignment::create([
                'student_id' => $d['student_id'], 'route_id' => $route->id, 'stop_id' => $d['stop_id'] ?? null, 'started_on' => $d['started_on'] ?? now()->toDateString(),
                'fee_amount' => $fee, 'student_fee_id' => $feeId, 'status' => 'active',
            ]);
        });

        return response()->json($a->load(['student:id,first_name,last_name', 'route:id,name', 'stop:id,name']), 201);
    }

    public function end(Request $request, int $id): JsonResponse
    {
        $a = Assignment::findOrFail($id);
        abort_unless($a->status === 'active', 422, 'این ثبت‌نام قبلاً پایان یافته است.');
        $a->update(['status' => 'ended', 'ended_on' => $request->input('ended_on', now()->toDateString())]);
        if ($request->boolean('cancel_fee', true)) {
            Fees::cancel($a->student_fee_id);
        }

        return response()->json($a->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        $a = Assignment::findOrFail($id);
        Fees::cancel($a->student_fee_id);
        $a->delete();

        return response()->json(null, 204);
    }
}
