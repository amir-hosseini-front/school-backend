<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Timetable\Models\Period;
use App\Modules\Timetable\Models\Slot;
use App\Modules\Timetable\Support\Resolver;
use App\Modules\Timetable\Support\TimetableAccess;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** برنامه هفتگی (ساخت و ویرایش خانه‌ها) و نمایش برنامه کلاس، معلم و شخصی */
class ScheduleController extends Controller
{
    /** فهرست‌های لازم برای ویرایشگر برنامه */
    public function meta(): JsonResponse
    {
        $year = AcademicYear::where('is_current', true)->first(['id', 'title']);

        return response()->json([
            'is_manager' => TimetableAccess::isManager(),
            'academic_year' => $year,
            'day_names' => TimetableAccess::DAY_NAMES,
            'periods' => Period::orderBy('sort_order')->orderBy('start_time')->get(),
            'classrooms' => Classroom::query()->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'grade_id', 'type']),
            'staff' => Staff::orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'photo_path'])
                ->map(fn ($s) => ['id' => $s->id, 'full_name' => $s->full_name]),
            'own_staff_id' => TimetableAccess::staffId(),
        ]);
    }

    /** شبکه هفتگی یک کلاس + خلاصه تخصیص‌ها (ساعت تعریف‌شده در برابر ساعت چیده‌شده) */
    public function classroom(int $id): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);
        $slots = Slot::where('classroom_id', $classroom->id)->get();

        $assignments = TeachingAssignment::where('classroom_id', $classroom->id)->where('academic_year_id', $classroom->academic_year_id)
            ->with(['subject:id,name', 'staff:id,first_name,last_name,photo_path'])->get()
            ->map(fn ($a) => [
                'subject_id' => $a->subject_id,
                'subject' => $a->subject?->name,
                'staff_id' => $a->staff_id,
                'staff' => $a->staff?->full_name,
                'weekly_hours' => (float) $a->weekly_hours,
                'placed' => $slots->where('subject_id', $a->subject_id)->where('staff_id', $a->staff_id)->count(),
            ])->values();

        return response()->json([
            'classroom' => $classroom->only(['id', 'name', 'grade_id', 'type']),
            'periods' => Period::orderBy('sort_order')->orderBy('start_time')->get(),
            'slots' => $slots->map(fn (Slot $s) => $this->slotRow($s))->values(),
            'assignments' => $assignments,
        ]);
    }

    /** شبکه هفتگی یک معلم (برای مدیر) */
    public function staff(int $id): JsonResponse
    {
        $staff = Staff::findOrFail($id);
        $years = AcademicYear::where('is_current', true)->pluck('id');
        $slots = Slot::where('staff_id', $staff->id)->whereIn('academic_year_id', $years)->get();
        $classNames = Classroom::pluck('name', 'id');

        return response()->json([
            'staff' => ['id' => $staff->id, 'full_name' => $staff->full_name],
            'periods' => Period::orderBy('sort_order')->orderBy('start_time')->get(),
            'slots' => $slots->map(fn (Slot $s) => $this->slotRow($s) + ['classroom_name' => $classNames[$s->classroom_id] ?? null])->values(),
            'weekly_hours' => $slots->count(),
        ]);
    }

    public function storeSlot(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        [$data, $classroom, $warnings] = $this->validatedSlot($request, null);

        $slot = new Slot($data);
        $slot->academic_year_id = $classroom->academic_year_id;
        $slot->save();

        return response()->json(['slot' => $this->slotRow($slot)] + ['warnings' => $warnings], 201);
    }

    public function updateSlot(Request $request, int $id): JsonResponse
    {
        $slot = Slot::findOrFail($id);
        [$data, $classroom, $warnings] = $this->validatedSlot($request, $slot);

        $slot->fill($data);
        $slot->academic_year_id = $classroom->academic_year_id;
        $slot->save();

        return response()->json(['slot' => $this->slotRow($slot)] + ['warnings' => $warnings]);
    }

    public function destroySlot(int $id): JsonResponse
    {
        Slot::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** کپی برنامه یک کلاس روی کلاس‌های دیگر هم‌پایه (فقط خانه‌هایی که تداخل ندارند) */
    public function copyClassroom(Request $request, int $id): JsonResponse
    {
        $source = Classroom::findOrFail($id);
        $d = $request->validate(['target_ids' => ['required', 'array', 'min:1', 'max:20'], 'target_ids.*' => ['integer']]);

        $copied = 0;
        $skipped = [];
        foreach (Classroom::whereIn('id', $d['target_ids'])->where('id', '!=', $source->id)->get() as $target) {
            foreach (Slot::where('classroom_id', $source->id)->get() as $s) {
                $assigned = TeachingAssignment::where('classroom_id', $target->id)->where('academic_year_id', $target->academic_year_id)
                    ->where('subject_id', $s->subject_id)->where('staff_id', $s->staff_id)->exists();
                if (! $assigned) {
                    $skipped[] = $target->name.' (بدون تخصیص تدریس)';

                    continue;
                }
                $busy = Slot::where('classroom_id', $target->id)->where('day', $s->day)->where('period_id', $s->period_id)->exists()
                    || Slot::where('academic_year_id', $target->academic_year_id)->where('staff_id', $s->staff_id)->where('day', $s->day)->where('period_id', $s->period_id)->exists();
                if ($busy) {
                    $skipped[] = $target->name;

                    continue;
                }
                $copy = new Slot(['classroom_id' => $target->id, 'day' => $s->day, 'period_id' => $s->period_id, 'subject_id' => $s->subject_id,
                    'staff_id' => $s->staff_id, 'kind' => $s->kind, 'note' => $s->note]);
                $copy->academic_year_id = $target->academic_year_id;
                $copy->save();
                $copied++;
            }
        }

        return response()->json(['copied' => $copied, 'skipped_classrooms' => array_values(array_unique($skipped))]);
    }

    /** برنامه واقعی (با تغییرات، تعطیلی و رویدادها) برای کلاس یا معلم؛ مدیر و معلم‌ها */
    public function view(Request $request): JsonResponse
    {
        $d = $request->validate([
            'scope' => ['required', Rule::in(['classroom', 'staff', 'school'])],
            'id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'summary' => ['nullable', 'boolean'],
        ]);
        [$from, $to] = TimetableAccess::range($d['from'] ?? null, $d['to'] ?? null);

        $scope = match ($d['scope']) {
            'classroom' => ['classroomIds' => [(int) ($d['id'] ?? 0)]],
            'staff' => ['staffId' => (int) ($d['id'] ?? 0)],
            default => [],
        };
        abort_if($d['scope'] !== 'school' && empty($d['id']), 422, 'شناسه کلاس یا معلم را مشخص کنید.');

        return response()->json($this->payload($from, $to, $scope, (bool) ($d['summary'] ?? false)));
    }

    /** برنامه شخصی: دانش‌آموز = کلاس‌های خودش، معلم = درس‌های خودش */
    public function my(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'summary' => ['nullable', 'boolean']]);
        [$from, $to] = TimetableAccess::range($d['from'] ?? null, $d['to'] ?? null);

        if ($student = TimetableAccess::student()) {
            $scope = ['classroomIds' => $student->classroomIds()];
            $who = ['type' => 'student', 'name' => $student->full_name];
        } elseif ($staffId = TimetableAccess::staffId()) {
            $scope = ['staffId' => $staffId];
            $who = ['type' => 'staff', 'name' => Staff::find($staffId)?->full_name];
        } else {
            abort(403, 'حساب شما به پرونده دانش‌آموز یا کارمند متصل نیست.');
        }

        return response()->json($this->payload($from, $to, $scope, (bool) ($d['summary'] ?? false)) + ['who' => $who]);
    }

    // ---------------------------------------------------------------- ابزارها

    private function payload(Carbon $from, Carbon $to, array $scope, bool $summary): array
    {
        $days = Resolver::range($from, $to, $scope);

        if ($summary) {
            $days = array_map(fn ($day) => [
                'date' => $day['date'],
                'weekday' => $day['weekday'],
                'holiday' => $day['holiday'],
                'lessons' => count(array_filter($day['items'], fn ($i) => $i['kind'] === 'lesson' && $i['status'] !== 'cancelled')),
                'changes' => count(array_filter($day['items'], fn ($i) => $i['kind'] === 'lesson' && $i['status'] !== 'normal')),
                'events' => array_values(array_map(fn ($i) => ['type' => $i['event_type'], 'title' => $i['title']], array_filter($day['items'], fn ($i) => $i['kind'] === 'event'))),
            ], $days);
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'periods' => Period::orderBy('sort_order')->orderBy('start_time')->get(['id', 'name', 'kind', 'start_time', 'end_time']),
            'days' => $days,
        ];
    }

    private function slotRow(Slot $s): array
    {
        return [
            'id' => $s->id, 'classroom_id' => $s->classroom_id, 'day' => $s->day, 'period_id' => $s->period_id,
            'subject_id' => $s->subject_id, 'staff_id' => $s->staff_id, 'room' => $s->room,
            'online_link' => $s->online_link, 'kind' => $s->kind, 'note' => $s->note,
        ];
    }

    /** @return array{0:array,1:Classroom,2:array} */
    private function validatedSlot(Request $request, ?Slot $existing): array
    {
        $school = SchoolContext::id();
        $d = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'day' => ['required', 'integer', 'between:0,6'],
            'period_id' => ['required', Rule::exists('timetable_periods', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'staff_id' => ['nullable', Rule::exists('staff', 'id')->where('school_id', $school)],
            'room' => ['nullable', 'string', 'max:60'],
            'online_link' => ['nullable', 'url', 'max:500'],
            'kind' => ['nullable', Rule::in(['regular', 'extracurricular'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $classroom = Classroom::findOrFail($d['classroom_id']);
        $period = Period::findOrFail($d['period_id']);
        if ($period->kind !== 'lesson') {
            throw ValidationException::withMessages(['period_id' => ['زنگ تفریح را نمی‌توان به درس اختصاص داد.']]);
        }

        // معلم باید برای همین کلاس و درس «تخصیص تدریس» داشته باشد
        $assigned = TeachingAssignment::where('classroom_id', $classroom->id)->where('subject_id', $d['subject_id'])
            ->where('academic_year_id', $classroom->academic_year_id)->get();
        if ($assigned->isEmpty()) {
            throw ValidationException::withMessages(['subject_id' => ['این درس برای این کلاس به هیچ معلمی تخصیص داده نشده است. ابتدا از بخش معلمان «تخصیص تدریس» را ثبت کنید.']]);
        }
        if (empty($d['staff_id'])) {
            if ($assigned->count() > 1) {
                throw ValidationException::withMessages(['staff_id' => ['برای این درس چند معلم تخصیص داده شده؛ معلم را انتخاب کنید.']]);
            }
            $d['staff_id'] = $assigned->first()->staff_id;
        } elseif (! $assigned->contains('staff_id', (int) $d['staff_id'])) {
            throw ValidationException::withMessages(['staff_id' => ['این معلم برای این کلاس و درس تخصیص تدریس ندارد.']]);
        }

        $year = $classroom->academic_year_id;
        $exceptId = $existing?->id;

        // ---- جلوگیری از تداخل
        $classClash = Slot::where('classroom_id', $classroom->id)->where('day', $d['day'])->where('period_id', $period->id)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();
        if ($classClash) {
            throw ValidationException::withMessages(['period_id' => ['این کلاس در همین روز و زنگ درس دیگری دارد.']]);
        }

        $teacherClash = Slot::where('academic_year_id', $year)->where('staff_id', $d['staff_id'])->where('day', $d['day'])->where('period_id', $period->id)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();
        if ($teacherClash) {
            $other = Classroom::find($teacherClash->classroom_id)?->name;
            throw ValidationException::withMessages(['staff_id' => ['تداخل معلم: این معلم در همین روز و زنگ در کلاس «'.$other.'» درس دارد.']]);
        }

        if (! empty($d['room'])) {
            $roomClash = Slot::where('academic_year_id', $year)->where('day', $d['day'])->where('period_id', $period->id)
                ->where('room', $d['room'])->where('classroom_id', '!=', $classroom->id)
                ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();
            if ($roomClash) {
                $other = Classroom::find($roomClash->classroom_id)?->name;
                throw ValidationException::withMessages(['room' => ['تداخل مکان: «'.$d['room'].'» در همین زنگ برای کلاس «'.$other.'» رزرو است.']]);
            }
        }

        // ---- هشدار (نه خطا): بیش‌تر از ساعت هفتگی تعریف‌شده
        $warnings = [];
        $assignment = $assigned->firstWhere('staff_id', (int) $d['staff_id']);
        $placed = Slot::where('classroom_id', $classroom->id)->where('subject_id', $d['subject_id'])->where('staff_id', $d['staff_id'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->count() + 1;
        if ($assignment && $placed > (float) $assignment->weekly_hours) {
            $warnings[] = 'تعداد زنگ‌های این درس ('.$placed.') از ساعت هفتگی تعریف‌شده ('.(float) $assignment->weekly_hours.') بیشتر شد.';
        }

        $d['kind'] = $d['kind'] ?? 'regular';

        return [$d, $classroom, $warnings];
    }
}
