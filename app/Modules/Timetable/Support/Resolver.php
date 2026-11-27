<?php

namespace App\Modules\Timetable\Support;

use App\Modules\Staff\Models\TeachingAssignment;
use App\Modules\Structure\Models\AcademicYear;
use App\Modules\Structure\Models\Classroom;
use App\Modules\Structure\Models\Subject;
use App\Modules\Timetable\Models\Change;
use App\Modules\Timetable\Models\Event;
use App\Modules\Timetable\Models\Holiday;
use App\Modules\Timetable\Models\Period;
use App\Modules\Timetable\Models\Slot;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * برنامه واقعی هر روز = برنامه هفتگی + تغییرات اضطراری + تعطیلی‌ها + رویدادها.
 *
 * محدوده (scope):
 *   classroomIds  فقط این کلاس‌ها (برنامه کلاس یا دانش‌آموز)
 *   staffId       فقط درس‌ها و رویدادهای این معلم (شامل کلاس‌هایی که جانشین او شده یا او جانشین شده)
 * بدون scope = کل مدرسه.
 */
final class Resolver
{
    /** @return array<int, array<string, mixed>> یک عنصر برای هر روز */
    public static function range(Carbon $from, Carbon $to, array $scope = []): array
    {
        $classroomIds = isset($scope['classroomIds']) ? array_values(array_map('intval', $scope['classroomIds'])) : null;
        $staffId = $scope['staffId'] ?? null;
        $fromIso = $from->toDateString();
        $toIso = $to->toDateString();

        $names = self::names();
        $periods = Period::orderBy('sort_order')->orderBy('start_time')->get()->keyBy('id');

        // ---- برنامه هفتگی
        $yearIds = AcademicYear::where('starts_on', '<=', $toIso)->where('ends_on', '>=', $fromIso)->pluck('id')->all()
            ?: AcademicYear::where('is_current', true)->pluck('id')->all();
        $slots = Slot::query()
            ->whereIn('academic_year_id', $yearIds)
            ->when($classroomIds !== null, fn ($q) => $q->whereIn('classroom_id', $classroomIds ?: [0]))
            ->get()->groupBy('day');

        // ---- تغییرها، تعطیلی‌ها، رویدادها
        $changes = Change::whereBetween('date', [$fromIso, $toIso])
            ->when($classroomIds !== null, fn ($q) => $q->whereIn('classroom_id', $classroomIds ?: [0]))
            ->get()->groupBy(fn (Change $c) => $c->date->toDateString());

        $holidays = Holiday::where('date_from', '<=', $toIso)->where('date_to', '>=', $fromIso)
            ->when($classroomIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('classroom_id')->orWhereIn('classroom_id', $classroomIds ?: [0])))
            ->get();

        $events = Event::where(function ($q) use ($fromIso, $toIso) {
            $q->where(fn ($w) => $w->where('repeat', 'none')->whereBetween('date', [$fromIso, $toIso]))
                ->orWhere(fn ($w) => $w->where('repeat', 'weekly')->where('date', '<=', $toIso)
                    ->where(fn ($u) => $u->whereNull('repeat_until')->orWhere('repeat_until', '>=', $fromIso)));
        })->get();

        $gradeIds = $classroomIds !== null && $classroomIds ? Classroom::whereIn('id', $classroomIds)->pluck('grade_id')->unique()->all() : [];
        $taughtClassIds = $staffId
            ? TeachingAssignment::where('staff_id', $staffId)->whereIn('academic_year_id', $yearIds)->pluck('classroom_id')->unique()->all()
            : [];
        $taughtGradeIds = $taughtClassIds ? Classroom::whereIn('id', $taughtClassIds)->pluck('grade_id')->unique()->all() : [];

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $iso = $d->toDateString();
            $weekday = TimetableAccess::weekday($d);

            $dayHolidays = $holidays->filter(fn (Holiday $h) => $h->date_from->toDateString() <= $iso && $h->date_to->toDateString() >= $iso);
            $schoolHoliday = $dayHolidays->first(fn (Holiday $h) => $h->classroom_id === null);
            $closedClasses = $dayHolidays->whereNotNull('classroom_id')->pluck('classroom_id')->all();

            $items = [];
            $dayChanges = $changes->get($iso, collect())->keyBy(fn (Change $c) => $c->classroom_id.'|'.$c->period_id);
            $used = [];

            if (! $schoolHoliday) {
                foreach ($slots->get($weekday, collect()) as $slot) {
                    if (in_array($slot->classroom_id, $closedClasses, true)) {
                        continue;
                    }
                    $change = $dayChanges->get($slot->classroom_id.'|'.$slot->period_id);
                    $used[$slot->classroom_id.'|'.$slot->period_id] = true;
                    $items[] = self::lessonItem($slot, $change, $periods, $names, $iso);
                }

                // کلاس اضافه (یا تغییرهایی که خانه برنامه‌شان حذف شده)
                foreach ($dayChanges as $key => $change) {
                    if (isset($used[$key]) || $change->type !== 'extra' || in_array($change->classroom_id, $closedClasses, true)) {
                        continue;
                    }
                    $items[] = self::lessonItem(null, $change, $periods, $names, $iso);
                }
            }

            // نگهداشتن فقط موارد مربوط به معلم
            if ($staffId) {
                $items = array_values(array_filter($items, fn ($i) => $i['staff']['id'] === $staffId || ($i['original']['staff']['id'] ?? null) === $staffId));
                foreach ($items as &$i) {
                    $i['role'] = $i['staff']['id'] === $staffId
                        ? (($i['original']['staff']['id'] ?? $staffId) !== $staffId ? 'substitute' : 'owner')
                        : 'replaced';
                }
                unset($i);
            }

            // رویدادها
            foreach ($events as $e) {
                if (! self::occursOn($e, $d, $weekday)) {
                    continue;
                }
                if (! self::eventVisible($e, $classroomIds, $gradeIds, $staffId, $taughtClassIds, $taughtGradeIds)) {
                    continue;
                }
                $items[] = [
                    'kind' => 'event',
                    'event_id' => $e->id,
                    'event_type' => $e->type,
                    'title' => $e->title,
                    'start' => $e->start_time,
                    'end' => $e->end_time,
                    'classroom' => $e->classroom_id ? ['id' => $e->classroom_id, 'name' => $names['classrooms'][$e->classroom_id] ?? null] : null,
                    'grade_id' => $e->grade_id,
                    'subject' => $e->subject_id ? ['id' => $e->subject_id, 'name' => $names['subjects'][$e->subject_id] ?? null] : null,
                    'staff' => $e->staff_id ? ['id' => $e->staff_id, 'name' => $names['staff'][$e->staff_id] ?? null] : null,
                    'room' => $e->room,
                    'online_link' => $e->online_link,
                    'notes' => $e->notes,
                    'status' => 'normal',
                ];
            }

            usort($items, fn ($a, $b) => strcmp((string) ($a['start'] ?? '99:99'), (string) ($b['start'] ?? '99:99')) ?: strcmp($a['kind'], $b['kind']));

            $days[] = [
                'date' => $iso,
                'weekday' => $weekday,
                'holiday' => $schoolHoliday ? ['title' => $schoolHoliday->title, 'kind' => $schoolHoliday->kind]
                    : ($classroomIds !== null && count($classroomIds) === 1 && $closedClasses ? ['title' => $dayHolidays->firstWhere('classroom_id', '!=', null)->title, 'kind' => 'class'] : null),
                'items' => $items,
            ];
        }

        return $days;
    }

    /** آیا معلم در این تاریخ و زنگ (با ساعت‌های هم‌پوشان) درس یا کلاس دیگری دارد؟ @return string|null توضیح تداخل */
    public static function staffConflict(int $staffId, Carbon $date, int $periodId, ?int $exceptClassroomId = null): ?string
    {
        $day = self::range($date, $date, ['staffId' => $staffId])[0];
        $period = Period::find($periodId);
        if (! $period) {
            return null;
        }

        foreach ($day['items'] as $i) {
            if ($i['kind'] !== 'lesson' || $i['status'] === 'cancelled' || ($i['role'] ?? 'owner') === 'replaced') {
                continue;
            }
            if ($exceptClassroomId && $i['classroom']['id'] === $exceptClassroomId && ($i['period_id'] ?? null) === $periodId) {
                continue;
            }
            if (self::overlap($period->start_time, $period->end_time, (string) $i['start'], (string) $i['end'])) {
                return 'این معلم در همان ساعت در کلاس «'.($i['classroom']['name'] ?? '').'» درس دارد.';
            }
        }

        return null;
    }

    public static function overlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart < $bEnd && $bStart < $aEnd;
    }

    // ---------------------------------------------------------------- داخلی

    /** @return array<string, mixed> */
    private static function lessonItem(?Slot $slot, ?Change $change, $periods, array $names, string $iso): array
    {
        $classroomId = $slot?->classroom_id ?? $change->classroom_id;
        $periodId = $slot?->period_id ?? $change->period_id;
        $period = $periods->get($periodId);

        $orig = $slot ? [
            'subject' => ['id' => $slot->subject_id, 'name' => $names['subjects'][$slot->subject_id] ?? null],
            'staff' => ['id' => $slot->staff_id, 'name' => $names['staff'][$slot->staff_id] ?? null],
            'room' => $slot->room,
        ] : null;

        $subjectId = $slot?->subject_id;
        $staffId = $slot?->staff_id;
        $room = $slot?->room;
        $link = $slot?->online_link;
        $start = $period?->start_time;
        $end = $period?->end_time;
        $status = 'normal';

        if ($change) {
            if ($change->type === 'cancel') {
                $status = 'cancelled';
            } else {
                $status = $change->type === 'extra' ? 'extra' : 'changed';
                $subjectId = $change->subject_id ?? $subjectId;
                $staffId = $change->staff_id ?? $staffId;
                $room = $change->room ?? $room;
                $link = $change->online_link ?? $link;
                $start = $change->start_time ?? $start;
                $end = $change->end_time ?? $end;
            }
        }

        return [
            'kind' => 'lesson',
            'slot_id' => $slot?->id,
            'period_id' => $periodId,
            'period_name' => $period?->name,
            'start' => $start,
            'end' => $end,
            'classroom' => ['id' => $classroomId, 'name' => $names['classrooms'][$classroomId] ?? null],
            'subject' => ['id' => $subjectId, 'name' => $subjectId ? ($names['subjects'][$subjectId] ?? null) : null],
            'staff' => ['id' => $staffId, 'name' => $staffId ? ($names['staff'][$staffId] ?? null) : null],
            'room' => $room,
            'online_link' => $link,
            'lesson_kind' => $slot?->kind ?? 'regular',
            'status' => $status,
            'change' => $change ? ['id' => $change->id, 'type' => $change->type, 'reason' => $change->reason] : null,
            'original' => $change && $orig ? $orig : null,
        ];
    }

    private static function occursOn(Event $e, Carbon $d, int $weekday): bool
    {
        $base = $e->date;
        if ($e->repeat === 'none') {
            return $base->isSameDay($d);
        }

        return $base->lte($d) && TimetableAccess::weekday($base) === $weekday && (! $e->repeat_until || $e->repeat_until->gte($d));
    }

    private static function eventVisible(Event $e, ?array $classroomIds, array $gradeIds, ?int $staffId, array $taughtClassIds, array $taughtGradeIds): bool
    {
        $schoolWide = ! $e->classroom_id && ! $e->grade_id;

        if ($staffId) {
            return $e->staff_id === $staffId || $schoolWide
                || ($e->classroom_id && in_array($e->classroom_id, $taughtClassIds, true))
                || ($e->grade_id && in_array($e->grade_id, $taughtGradeIds, true));
        }
        if ($classroomIds !== null) {
            return $schoolWide
                || ($e->classroom_id && in_array($e->classroom_id, $classroomIds, true))
                || ($e->grade_id && in_array($e->grade_id, $gradeIds, true));
        }

        return true;
    }

    /** نام‌ها برای نمایش (بدون بارگذاری مدل‌های سنگین) */
    private static function names(): array
    {
        $school = SchoolContext::id();

        return [
            'subjects' => Subject::pluck('name', 'id')->all(),
            'classrooms' => Classroom::pluck('name', 'id')->all(),
            'staff' => DB::table('staff')->where('school_id', $school)->get(['id', 'first_name', 'last_name'])
                ->mapWithKeys(fn ($s) => [$s->id => trim($s->first_name.' '.$s->last_name)])->all(),
        ];
    }
}
