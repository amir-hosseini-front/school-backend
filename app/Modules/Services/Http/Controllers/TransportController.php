<?php

namespace App\Modules\Services\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Services\Models\Assignment;
use App\Modules\Services\Models\TransportLog;
use App\Modules\Services\Models\TransportRoute;
use App\Modules\Services\Support\Guardians;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** فهرست سوار/پیاده شدن روزانه */
class TransportController extends Controller
{
    private const EVENTS = ['morning' => ['board' => 'سوار شد', 'alight' => 'در مدرسه پیاده شد'], 'afternoon' => ['board' => 'در مدرسه سوار شد', 'alight' => 'پیاده شد']];

    public function roster(Request $request): JsonResponse
    {
        $d = $request->validate(['route_id' => ['required', 'integer', 'exists:transport_routes,id'], 'date' => ['nullable', 'date'], 'direction' => ['nullable', 'in:morning,afternoon']]);
        $date = $d['date'] ?? now()->toDateString();
        $dir = $d['direction'] ?? 'morning';
        $route = TransportRoute::with(['vehicle.driver', 'stops'])->findOrFail($d['route_id']);

        $logs = TransportLog::where('route_id', $route->id)->where('log_date', $date)->where('direction', $dir)->get()->groupBy('student_id');
        $rows = Assignment::with(['student:id,first_name,last_name,student_code,current_classroom_id', 'stop:id,name,sort_order'])
            ->where('route_id', $route->id)->where('status', 'active')->get()
            ->sortBy(fn ($a) => [$a->stop?->sort_order ?? 999, $a->student?->last_name])
            ->map(function ($a) use ($logs) {
                $l = $logs[$a->student_id] ?? collect();

                return [
                    'student_id' => $a->student_id, 'name' => trim(($a->student?->first_name ?? '').' '.($a->student?->last_name ?? '')), 'student_code' => $a->student?->student_code,
                    'stop' => $a->stop?->name, 'board' => $l->firstWhere('event', 'board')?->logged_at, 'alight' => $l->firstWhere('event', 'alight')?->logged_at,
                ];
            })->values();

        return response()->json(['route' => $route, 'date' => $date, 'direction' => $dir, 'rows' => $rows]);
    }

    /** ثبت سوار/پیاده شدن یک یا چند دانش‌آموز (تکراری نادیده گرفته می‌شود) */
    public function log(Request $request): JsonResponse
    {
        $d = $request->validate([
            'route_id' => ['required', 'integer', 'exists:transport_routes,id'], 'student_ids' => ['required', 'array', 'min:1', 'max:100'], 'student_ids.*' => ['integer'],
            'direction' => ['required', 'in:morning,afternoon'], 'event' => ['required', 'in:board,alight'], 'date' => ['nullable', 'date'], 'notify' => ['nullable', 'boolean'],
        ]);
        $date = $d['date'] ?? now()->toDateString();
        $assigned = Assignment::where('route_id', $d['route_id'])->where('status', 'active')->whereIn('student_id', $d['student_ids'])->pluck('student_id')->all();
        abort_if(array_diff($d['student_ids'], $assigned), 422, 'بعضی از دانش‌آموزان در این مسیر ثبت‌نام فعال ندارند.');

        $created = 0;
        foreach ($d['student_ids'] as $sid) {
            $log = TransportLog::firstOrCreate(
                ['student_id' => $sid, 'log_date' => $date, 'direction' => $d['direction'], 'event' => $d['event']],
                ['route_id' => $d['route_id'], 'logged_at' => now(), 'user_id' => $request->user()->id]
            );
            if ($log->wasRecentlyCreated) {
                $created++;
                if ($request->boolean('notify', true)) {
                    $student = Student::find($sid);
                    $student && Guardians::notify($student, 'سرویس مدرسه', $student->full_name.' '.self::EVENTS[$d['direction']][$d['event']].' ('.now()->format('H:i').')', 'transport', 'transport:'.$sid.':'.$date.':'.$d['direction'].':'.$d['event']);
                }
            }
        }

        return response()->json(['created' => $created]);
    }
}
