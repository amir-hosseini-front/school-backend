<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Substitution;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Timetable\Models\Change;
use App\Modules\Timetable\Models\Holiday;
use App\Modules\Timetable\Models\Period;
use App\Modules\Timetable\Models\Slot;
use App\Modules\Timetable\Support\Resolver;
use App\Modules\Timetable\Support\ScheduleNotifier;
use App\Modules\Timetable\Support\TimetableAccess;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تغییر اضطراری برنامه: لغو کلاس، معلم جانشین، درس/مکان/ساعت جایگزین، کلاس اضافه */
class ChangeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'classroom_id' => ['nullable', 'integer']]);
        $from = $d['from'] ?? now()->subDays(7)->toDateString();
        $to = $d['to'] ?? now()->addDays(30)->toDateString();

        $rows = Change::whereBetween('date', [$from, $to])
            ->when(! empty($d['classroom_id']), fn ($q) => $q->where('classroom_id', $d['classroom_id']))
            ->orderByDesc('date')->limit(300)->get();

        $class = Classroom::pluck('name', 'id');
        $period = Period::pluck('name', 'id');
        $subject = \App\Modules\Structure\Models\Subject::pluck('name', 'id');
        $staff = DB::table('staff')->where('school_id', SchoolContext::id())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($s) => [$s->id => trim($s->first_name.' '.$s->last_name)]);

        return response()->json(['data' => $rows->map(fn (Change $c) => $c->toArray() + [
            'classroom_name' => $class[$c->classroom_id] ?? null,
            'period_name' => $period[$c->period_id] ?? null,
            'subject_name' => $c->subject_id ? ($subject[$c->subject_id] ?? null) : null,
            'staff_name' => $c->staff_id ? ($staff[$c->staff_id] ?? null) : null,
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        return $this->save($request, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, Change::findOrFail($id));
    }

    public function destroy(int $id): JsonResponse
    {
        $c = Change::findOrFail($id);
        DB::transaction(function () use ($c) {
            if ($c->substitution_id) {
                Substitution::where('id', $c->substitution_id)->delete();
            }
            $c->delete();
        });

        return response()->json(null, 204);
    }

    private function save(Request $request, ?Change $existing): JsonResponse
    {
        $school = SchoolContext::id();
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $request->merge(['start_time' => Digits::toLatin((string) $request->input('start_time')) ?: null, 'end_time' => Digits::toLatin((string) $request->input('end_time')) ?: null]);

        $d = $request->validate([
            'date' => ['required', 'date'],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'period_id' => ['required', Rule::exists('timetable_periods', 'id')->where('school_id', $school)],
            'type' => ['required', Rule::in(['cancel', 'change', 'extra'])],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
            'room' => ['nullable', 'string', 'max:60'],
            'online_link' => ['nullable', 'url', 'max:500'],
            'start_time' => $time,
            'end_time' => $time,
            'reason' => ['nullable', 'string', 'max:255'],
            'notify' => ['nullable', 'boolean'],
        ]);

        $date = Carbon::parse($d['date'])->startOfDay();
        $classroom = Classroom::findOrFail($d['classroom_id']);
        $period = Period::findOrFail($d['period_id']);

        if (($d['start_time'] ?? null) && ($d['end_time'] ?? null) && $d['end_time'] <= $d['start_time']) {
            throw ValidationException::withMessages(['end_time' => ['ساعت پایان باید بعد از ساعت شروع باشد.']]);
        }

        $holiday = Holiday::where('date_from', '<=', $date->toDateString())->where('date_to', '>=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('classroom_id')->orWhere('classroom_id', $classroom->id))->first();
        if ($holiday) {
            throw ValidationException::withMessages(['date' => ["این روز تعطیل است ({$holiday->title})."]]);
        }

        $slot = Slot::where('classroom_id', $classroom->id)->where('day', TimetableAccess::weekday($date))->where('period_id', $period->id)
            ->where('academic_year_id', $classroom->academic_year_id)->first();

        if ($d['type'] === 'extra') {
            if ($slot) {
                throw ValidationException::withMessages(['period_id' => ['در این زنگ برنامه‌ای ثبت شده است؛ به‌جای «کلاس اضافه» از «تغییر» یا «لغو» استفاده کنید.']]);
            }
            if (empty($d['subject_id']) || empty($d['staff_id'])) {
                throw ValidationException::withMessages(['subject_id' => ['برای کلاس اضافه، درس و معلم را مشخص کنید.']]);
            }
        } else {
            if (! $slot) {
                throw ValidationException::withMessages(['period_id' => ['در این کلاس و زنگ برنامه‌ای ثبت نشده است. برای افزودن کلاس از «کلاس اضافه» استفاده کنید.']]);
            }
            if ($d['type'] === 'change' && ! array_filter([$d['subject_id'] ?? null, $d['staff_id'] ?? null, $d['room'] ?? null, $d['online_link'] ?? null, $d['start_time'] ?? null, $d['end_time'] ?? null])) {
                throw ValidationException::withMessages(['type' => ['حداقل یکی از موارد تغییر (معلم، درس، مکان، لینک یا ساعت) را وارد کنید.']]);
            }
        }

        // معلم جانشین نباید همان ساعت جای دیگری درس داشته باشد
        $newStaff = $d['type'] === 'cancel' ? null : ($d['staff_id'] ?? null);
        if ($newStaff && (! $slot || (int) $newStaff !== (int) $slot->staff_id)) {
            if ($msg = Resolver::staffConflict((int) $newStaff, $date, $period->id, $classroom->id)) {
                throw ValidationException::withMessages(['staff_id' => [$msg]]);
            }
        }

        $change = DB::transaction(function () use ($d, $existing, $slot, $classroom, $period, $date, $newStaff) {
            $change = $existing ?? Change::where('date', $date->toDateString())->where('classroom_id', $classroom->id)->where('period_id', $period->id)->first() ?? new Change();
            $change->fill([
                'date' => $date->toDateString(), 'classroom_id' => $classroom->id, 'period_id' => $period->id, 'type' => $d['type'],
                'subject_id' => $d['type'] === 'cancel' ? null : ($d['subject_id'] ?? null),
                'staff_id' => $newStaff,
                'room' => $d['type'] === 'cancel' ? null : ($d['room'] ?? null),
                'online_link' => $d['type'] === 'cancel' ? null : ($d['online_link'] ?? null),
                'start_time' => $d['type'] === 'cancel' ? null : ($d['start_time'] ?? null),
                'end_time' => $d['type'] === 'cancel' ? null : ($d['end_time'] ?? null),
                'reason' => $d['reason'] ?? null,
            ]);
            $change->slot_id = $slot?->id;
            $change->created_by ??= Auth::id();
            $change->save();

            // ثبت در «جانشین معلم» (ماژول کارکنان) برای گزارش و محاسبه حق‌التدریس
            $substitute = $slot && $newStaff && (int) $newStaff !== (int) $slot->staff_id;
            if ($substitute) {
                $sub = ($change->substitution_id ? Substitution::find($change->substitution_id) : null) ?? new Substitution();
                $sub->fill([
                    'date' => $date->toDateString(), 'absent_staff_id' => $slot->staff_id, 'substitute_staff_id' => $newStaff,
                    'classroom_id' => $classroom->id, 'subject_id' => $d['subject_id'] ?? $slot->subject_id,
                    'period' => $period->name, 'reason' => $d['reason'] ?? null,
                ])->save();
                $change->forceFill(['substitution_id' => $sub->id])->save();
            } elseif ($change->substitution_id) {
                Substitution::where('id', $change->substitution_id)->delete();
                $change->forceFill(['substitution_id' => null])->save();
            }

            return $change;
        });

        $queued = ! empty($d['notify']) ? ScheduleNotifier::forChange($change->fresh()) : 0;

        return response()->json(['change' => $change, 'queued_notifications' => $queued], $existing ? 200 : 201);
    }
}
