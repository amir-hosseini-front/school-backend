<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\DailyAttendance;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffLeave;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** برگه حضور و غیاب روزانه کارکنان (مدیریت) */
class StaffSheetController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date']]);

        $staff = Staff::whereIn('status', ['active', 'on_leave'])
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'personnel_code', 'staff_type', 'photo_path']);

        $ids = $staff->pluck('id');
        $records = DailyAttendance::where('attendance_date', $data['date'])->whereIn('staff_id', $ids)->get()->keyBy('staff_id');

        // مرخصی/مأموریت تأییدشده در همان روز
        $leaves = StaffLeave::whereIn('staff_id', $ids)->where('status', 'approved')
            ->whereDate('starts_on', '<=', $data['date'])->whereDate('ends_on', '>=', $data['date'])
            ->get()->keyBy('staff_id');

        return response()->json([
            'date' => $data['date'],
            'taken' => $records->isNotEmpty(),
            'rows' => $staff->map(fn ($s) => [
                'staff' => $s,
                'record' => ($r = $records->get($s->id)) ? $r->only(['status', 'arrival_time', 'departure_time', 'late_minutes', 'early_leave', 'reason', 'id']) : null,
                'leave' => ($l = $leaves->get($s->id)) ? ['type' => $l->type, 'minutes' => $l->minutes] : null,
            ])->values(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $school = SchoolContext::id();
        abort_unless($school, 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.staff_id' => ['required', 'integer', Rule::exists('staff', 'id')->where('school_id', $school)],
            'rows.*.status' => ['required', Rule::in(DailyAttendance::STATUSES)],
            'rows.*.arrival_time' => $time,
            'rows.*.departure_time' => $time,
            'rows.*.late_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'rows.*.early_leave' => ['boolean'],
            'rows.*.reason' => ['nullable', 'string', 'max:500'],
        ]);

        $rows = collect($data['rows'])->keyBy('staff_id');

        DB::transaction(function () use ($rows, $data) {
            foreach ($rows as $staffId => $row) {
                $record = DailyAttendance::where('staff_id', $staffId)->where('attendance_date', $data['date'])->first() ?? new DailyAttendance;
                $record->fill([
                    'status' => $row['status'],
                    'arrival_time' => $row['arrival_time'] ?? null,
                    'departure_time' => $row['departure_time'] ?? null,
                    'late_minutes' => $row['status'] === 'late' ? ($row['late_minutes'] ?? null) : null,
                    'early_leave' => (bool) ($row['early_leave'] ?? false),
                    'reason' => $row['reason'] ?? null,
                ]);

                if (! $record->exists) {
                    $record->forceFill(['subject_type' => 'staff', 'staff_id' => $staffId, 'attendance_date' => $data['date'], 'created_by' => Auth::id()]);
                }
                $record->forceFill(['updated_by' => Auth::id()])->save();
            }
        });

        return response()->json(['saved' => $rows->count()]);
    }
}
