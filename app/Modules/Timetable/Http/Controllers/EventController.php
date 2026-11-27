<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Timetable\Models\Event;
use App\Modules\Timetable\Models\Holiday;
use App\Modules\Timetable\Support\Resolver;
use App\Modules\Timetable\Support\ScheduleNotifier;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** برنامه امتحانات، جلسات اولیا، فوق‌برنامه، کلاس آنلاین و سایر رویدادها */
class EventController extends Controller
{
    public const TYPES = ['exam', 'parent_meeting', 'extracurricular', 'online_class', 'other'];

    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'type' => ['nullable', Rule::in(self::TYPES)]]);
        $from = $d['from'] ?? now()->subDays(7)->toDateString();
        $to = $d['to'] ?? now()->addDays(60)->toDateString();

        $rows = Event::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('repeat', 'none')->whereBetween('date', [$from, $to]))
                ->orWhere(fn ($w) => $w->where('repeat', 'weekly')->where('date', '<=', $to)->where(fn ($u) => $u->whereNull('repeat_until')->orWhere('repeat_until', '>=', $from))))
            ->when(! empty($d['type']), fn ($q) => $q->where('type', $d['type']))
            ->orderBy('date')->orderBy('start_time')->limit(500)->get();

        $class = Classroom::pluck('name', 'id');

        return response()->json(['data' => $rows->map(fn (Event $e) => $e->toArray() + ['classroom_name' => $e->classroom_id ? ($class[$e->classroom_id] ?? null) : null])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        [$d, $warnings] = $this->validated($request, null);

        $e = new Event($d);
        $e->created_by = $request->user()?->id;
        $e->save();

        $queued = $request->boolean('notify') ? ScheduleNotifier::forEvent($e->fresh()) : 0;

        return response()->json(['event' => $e, 'warnings' => $warnings, 'queued_notifications' => $queued], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $e = Event::findOrFail($id);
        [$d, $warnings] = $this->validated($request, $e);
        $e->fill($d)->save();

        $queued = $request->boolean('notify') ? ScheduleNotifier::forEvent($e->fresh()) : 0;

        return response()->json(['event' => $e, 'warnings' => $warnings, 'queued_notifications' => $queued]);
    }

    public function destroy(int $id): JsonResponse
    {
        Event::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** @return array{0:array,1:array} */
    private function validated(Request $request, ?Event $existing): array
    {
        $school = SchoolContext::id();
        $request->merge(['start_time' => Digits::toLatin((string) $request->input('start_time')) ?: null, 'end_time' => Digits::toLatin((string) $request->input('end_time')) ?: null]);
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $d = $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date'],
            'start_time' => $time,
            'end_time' => $time,
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', $school)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
            'room' => ['nullable', 'string', 'max:60'],
            'online_link' => ['nullable', 'url', 'max:500'],
            'repeat' => ['nullable', Rule::in(['none', 'weekly'])],
            'repeat_until' => ['nullable', 'date', 'after_or_equal:date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (($d['start_time'] ?? null) && ($d['end_time'] ?? null) && $d['end_time'] <= $d['start_time']) {
            throw ValidationException::withMessages(['end_time' => ['ساعت پایان باید بعد از ساعت شروع باشد.']]);
        }
        if (! empty($d['classroom_id'])) {
            $d['grade_id'] = null; // کلاس مشخص، پایه را بی‌اثر می‌کند
        }
        $d['repeat'] = $d['repeat'] ?? 'none';
        if ($d['repeat'] === 'none') {
            $d['repeat_until'] = null;
        }
        if ($d['type'] === 'online_class' && empty($d['online_link'])) {
            throw ValidationException::withMessages(['online_link' => ['برای کلاس آنلاین، لینک ورود را وارد کنید.']]);
        }

        $warnings = [];
        $holiday = Holiday::where('date_from', '<=', $d['date'])->where('date_to', '>=', $d['date'])
            ->where(fn ($q) => $q->whereNull('classroom_id')->when(! empty($d['classroom_id']), fn ($w) => $w->orWhere('classroom_id', $d['classroom_id'])))->first();
        if ($holiday) {
            $warnings[] = "این تاریخ در تقویم تعطیل است ({$holiday->title}).";
        }

        if ($d['type'] === 'exam') {
            $warnings = array_merge($warnings, $this->examConflicts($d, $existing?->id));
        }

        return [$d, $warnings];
    }

    /** امتحان هم‌زمان یا هم‌روز برای مخاطبان مشترک: هم‌پوشانی ساعت = خطا، هم‌روز = هشدار */
    private function examConflicts(array $d, ?int $exceptId): array
    {
        $gradeOf = Classroom::pluck('grade_id', 'id');
        $mineGrade = $d['grade_id'] ?? (! empty($d['classroom_id']) ? ($gradeOf[$d['classroom_id']] ?? null) : null);
        $mineAll = empty($d['classroom_id']) && empty($d['grade_id']);

        $warnings = [];
        $others = Event::where('type', 'exam')->where('date', $d['date'])->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->get();

        foreach ($others as $o) {
            $theirGrade = $o->grade_id ?? ($o->classroom_id ? ($gradeOf[$o->classroom_id] ?? null) : null);
            $theirAll = ! $o->classroom_id && ! $o->grade_id;
            $sameAudience = $mineAll || $theirAll
                || (! empty($d['classroom_id']) && $o->classroom_id === (int) $d['classroom_id'])
                || ($mineGrade && $theirGrade && $mineGrade === $theirGrade && (empty($d['classroom_id']) || ! $o->classroom_id || $o->classroom_id === (int) $d['classroom_id']));
            if (! $sameAudience) {
                continue;
            }

            if (($d['start_time'] ?? null) && ($d['end_time'] ?? null) && $o->start_time && $o->end_time
                && Resolver::overlap($d['start_time'], $d['end_time'], $o->start_time, $o->end_time)) {
                throw ValidationException::withMessages(['start_time' => ["تداخل امتحان: «{$o->title}» در همین روز و ساعت برای همین مخاطبان ثبت شده است ({$o->start_time} تا {$o->end_time})."]]);
            }
            $warnings[] = "امتحان دیگری هم در همین روز برای همین مخاطبان ثبت شده است: «{$o->title}».";
        }

        return $warnings;
    }
}
