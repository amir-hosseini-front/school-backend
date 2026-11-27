<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Homework\Models\Homework;
use App\Modules\Homework\Models\HomeworkSubmission;
use App\Modules\OnlineExam\Models\Exam;
use App\Modules\OnlineExam\Models\ExamAttempt;
use App\Modules\Structure\Models\Subject;
use App\Modules\Timetable\Models\Event;
use App\Modules\Timetable\Models\StudyItem;
use App\Modules\Timetable\Support\Resolver;
use App\Modules\Timetable\Support\TimetableAccess;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** برنامه مطالعه فردی دانش‌آموز + پیشنهاد زمان مطالعه بر اساس تکالیف و امتحان‌های پیش‌رو */
class StudyController extends Controller
{
    private const BLOCK_MIN = 45;     // طول هر بلوک مطالعه
    private const GAP_MIN = 10;       // استراحت بین بلوک‌ها
    private const HORIZON_DAYS = 7;   // تا چند روز آینده برنامه پیشنهاد می‌شود
    /** پنجره‌های مطالعه در روز (ساعت شروع، پایان) */
    private const WINDOWS = [['16:00', '21:00']];
    private const WEEKEND_WINDOWS = [['09:00', '12:00'], ['16:00', '21:00']];

    public function index(Request $request): JsonResponse
    {
        $student = TimetableAccess::requireStudent();
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        [$from, $to] = TimetableAccess::range($d['from'] ?? null, $d['to'] ?? null, 14);

        $subjects = Subject::pluck('name', 'id');
        $rows = StudyItem::where('student_id', $student->id)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')->orderBy('start_time')->get();

        return response()->json(['data' => $rows->map(fn (StudyItem $i) => $i->toArray() + ['subject_name' => $i->subject_id ? ($subjects[$i->subject_id] ?? null) : null])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $student = TimetableAccess::requireStudent();
        $d = $this->validated($request);

        $this->assertNoOverlap($student->id, $d, null);

        $item = new StudyItem($d);
        $item->student_id = $student->id;
        $item->source = $request->input('source') && in_array($request->input('source'), ['homework', 'exam'], true) ? $request->input('source') : 'manual';
        $item->source_id = $item->source === 'manual' ? null : (int) $request->input('source_id');
        $item->save();

        return response()->json($item, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $student = TimetableAccess::requireStudent();
        $item = StudyItem::where('student_id', $student->id)->findOrFail($id);

        // فقط علامت «انجام شد» (بدون تغییر زمان)
        if ($request->has('is_done') && ! $request->hasAny(['date', 'start_time', 'title'])) {
            $item->is_done = $request->boolean('is_done');
            $item->save();

            return response()->json($item);
        }

        $d = $this->validated($request);
        $this->assertNoOverlap($student->id, $d, $item->id);
        $item->fill($d)->save();

        return response()->json($item);
    }

    public function destroy(int $id): JsonResponse
    {
        $student = TimetableAccess::requireStudent();
        StudyItem::where('student_id', $student->id)->findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /**
     * پیشنهاد برنامه مطالعه برای ۷ روز آینده.
     * - هر تکلیف انجام‌نشده: یک بلوک پیش از سررسید
     * - هر امتحان: تا ۳ بلوک در روزهای مختلف پیش از امتحان
     * بلوک‌ها در ساعت‌های آزاد عصر قرار می‌گیرند (بدون هم‌پوشانی با کلاس، رویداد و مطالعه‌های ثبت‌شده).
     */
    public function suggestions(): JsonResponse
    {
        $student = TimetableAccess::requireStudent();
        $today = now()->startOfDay();
        $end = $today->copy()->addDays(self::HORIZON_DAYS - 1);
        $classIds = $student->classroomIds();
        $gradeIds = $classIds ? DB::table('classrooms')->whereIn('id', $classIds)->pluck('grade_id')->unique()->all() : [];
        $subjects = Subject::pluck('name', 'id');

        // ---- کارهای پیش‌رو
        $tasks = [];

        $hw = Homework::query()
            ->where(function ($w) use ($classIds, $student) {
                $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classIds ?: [0]))
                    ->orWhereIn('id', DB::table('homework_students')->where('student_id', $student->id)->select('homework_id'));
            })
            ->whereDate('due_at', '>=', $today->toDateString())->whereDate('due_at', '<=', $end->toDateString())->get();
        $done = HomeworkSubmission::where('student_id', $student->id)->whereIn('homework_id', $hw->pluck('id'))->whereIn('status', ['submitted', 'reviewed'])->pluck('homework_id')->all();
        foreach ($hw as $h) {
            if (in_array($h->id, $done, true)) {
                continue;
            }
            $tasks[] = ['source' => 'homework', 'source_id' => $h->id, 'title' => 'انجام تکلیف: '.$h->title, 'subject_id' => $h->subject_id,
                'deadline' => Carbon::parse($h->due_at)->startOfDay(), 'blocks' => 1,
                'reason' => 'سررسید '.Carbon::parse($h->due_at)->format('Y-m-d')];
        }

        $exams = Event::where('type', 'exam')->where('repeat', 'none')->whereBetween('date', [$today->copy()->addDay()->toDateString(), $end->copy()->addDays(3)->toDateString()])
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('classroom_id')->whereNull('grade_id'))
                ->orWhereIn('classroom_id', $classIds ?: [0])->orWhereIn('grade_id', $gradeIds ?: [0]))->get();
        foreach ($exams as $e) {
            $daysLeft = (int) $today->diffInDays(Carbon::parse($e->date)->startOfDay());
            $tasks[] = ['source' => 'exam', 'source_id' => $e->id, 'title' => 'مرور برای امتحان: '.$e->title, 'subject_id' => $e->subject_id,
                'deadline' => Carbon::parse($e->date)->startOfDay()->subDay(), 'blocks' => min(3, max(1, $daysLeft)),
                'reason' => 'امتحان در '.Carbon::parse($e->date)->format('Y-m-d')];
        }

        $online = Exam::query()->where('is_published', true)->where('mode', 'timed')
            ->where(fn ($w) => $w->where(fn ($c) => $c->where('target', 'class')->whereIn('classroom_id', $classIds ?: [0]))
                ->orWhereIn('id', DB::table('online_exam_students')->where('student_id', $student->id)->select('exam_id')))
            ->whereBetween('ends_at', [$today->copy()->addDay()->toDateTimeString(), $end->copy()->addDays(2)->endOfDay()->toDateTimeString()])->get();
        $attempted = ExamAttempt::where('student_id', $student->id)->whereIn('exam_id', $online->pluck('id'))->pluck('exam_id')->all();
        foreach ($online as $x) {
            if (in_array($x->id, $attempted, true)) {
                continue;
            }
            $tasks[] = ['source' => 'exam', 'source_id' => 100000 + $x->id, 'title' => 'آمادگی برای آزمون آنلاین: '.$x->title, 'subject_id' => $x->subject_id,
                'deadline' => Carbon::parse($x->ends_at)->startOfDay()->subDay(), 'blocks' => 1,
                'reason' => 'مهلت آزمون '.Carbon::parse($x->ends_at)->format('Y-m-d')];
        }

        // کارهایی که قبلاً برایشان برنامه ثبت شده، دوباره پیشنهاد نمی‌شوند
        $existing = StudyItem::where('student_id', $student->id)->whereBetween('date', [$today->toDateString(), $end->copy()->addDays(3)->toDateString()])->get();
        $planned = $existing->whereIn('source', ['homework', 'exam'])->groupBy(fn ($i) => $i->source.':'.$i->source_id)->map->count();

        // ---- ساعت‌های آزاد هر روز
        $busy = [];  // date => [[start,end], ...]
        foreach ($existing as $i) {
            $busy[$i->date->toDateString()][] = [$i->start_time, $i->end_time];
        }
        foreach (Resolver::range($today, $end, ['classroomIds' => $classIds]) as $day) {
            foreach ($day['items'] as $it) {
                if (($it['status'] ?? '') !== 'cancelled' && ! empty($it['start']) && ! empty($it['end'])) {
                    $busy[$day['date']][] = [$it['start'], $it['end']];
                }
            }
        }

        $free = []; // date => [[start,end], ...] بلوک‌های ۴۵ دقیقه‌ای آزاد
        for ($d = $today->copy(); $d->lte($end); $d->addDay()) {
            $iso = $d->toDateString();
            $windows = in_array(TimetableAccess::weekday($d), [5, 6], true) ? self::WEEKEND_WINDOWS : self::WINDOWS;
            $blocks = [];
            foreach ($windows as [$ws, $we]) {
                $cursor = $this->minutes($ws);
                if ($d->isSameDay($today)) {
                    $cursor = max($cursor, (int) ceil((now()->hour * 60 + now()->minute + 15) / 15) * 15);
                }
                while ($cursor + self::BLOCK_MIN <= $this->minutes($we)) {
                    $s = $this->hhmm($cursor);
                    $e = $this->hhmm($cursor + self::BLOCK_MIN);
                    $clash = collect($busy[$iso] ?? [])->contains(fn ($b) => Resolver::overlap($s, $e, $b[0], $b[1]));
                    if (! $clash) {
                        $blocks[] = [$s, $e];
                        $cursor += self::BLOCK_MIN + self::GAP_MIN;
                    } else {
                        $cursor += 15;
                    }
                }
            }
            $free[$iso] = $blocks;
        }

        // ---- چیدن: زودترین مهلت اول؛ هر بلوک روی روزی با کمترین بار و ترجیحاً روز تازه برای همان کار
        usort($tasks, fn ($a, $b) => $a['deadline'] <=> $b['deadline']);
        $load = array_fill_keys(array_keys($free), 0);
        $suggestions = [];
        $unplaced = [];

        foreach ($tasks as $t) {
            $need = $t['blocks'] - (int) ($planned[$t['source'].':'.$t['source_id']] ?? 0);
            $usedDays = [];
            $placed = 0;

            while ($placed < $need) {
                $cands = [];
                foreach ($free as $iso => $blocks) {
                    if (! $blocks) {
                        continue;
                    }
                    $dayStart = Carbon::parse($iso)->startOfDay();
                    if ($dayStart->gt($t['deadline'])) {
                        continue;
                    }
                    $cands[] = [$iso, isset($usedDays[$iso]) ? 1 : 0, $load[$iso]];
                }
                if (! $cands) {
                    break;
                }
                usort($cands, fn ($a, $b) => [$a[1], $a[2], $a[0]] <=> [$b[1], $b[2], $b[0]]);
                $iso = $cands[0][0];
                [$s, $e] = array_shift($free[$iso]);
                $load[$iso]++;
                $usedDays[$iso] = true;
                $placed++;
                $suggestions[] = ['date' => $iso, 'start_time' => $s, 'end_time' => $e, 'title' => $t['title'], 'subject_id' => $t['subject_id'],
                    'subject_name' => $t['subject_id'] ? ($subjects[$t['subject_id']] ?? null) : null,
                    'source' => $t['source'], 'source_id' => $t['source_id'], 'reason' => $t['reason']];
            }
            if ($placed < $need) {
                $unplaced[] = ['title' => $t['title'], 'reason' => $t['reason'], 'missing_blocks' => $need - $placed];
            }
        }

        usort($suggestions, fn ($a, $b) => [$a['date'], $a['start_time']] <=> [$b['date'], $b['start_time']]);

        return response()->json(['suggestions' => $suggestions, 'unplaced' => $unplaced, 'block_minutes' => self::BLOCK_MIN]);
    }

    // ---------------------------------------------------------------- ابزارها

    private function validated(Request $request): array
    {
        $request->merge(['start_time' => Digits::toLatin((string) $request->input('start_time')), 'end_time' => Digits::toLatin((string) $request->input('end_time'))]);
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $d = $request->validate([
            'date' => ['required', 'date'],
            'start_time' => $time,
            'end_time' => $time,
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', SchoolContext::id())],
            'title' => ['required', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($d['end_time'] <= $d['start_time']) {
            throw ValidationException::withMessages(['end_time' => ['ساعت پایان باید بعد از ساعت شروع باشد.']]);
        }

        return $d;
    }

    private function assertNoOverlap(int $studentId, array $d, ?int $exceptId): void
    {
        $clash = StudyItem::where('student_id', $studentId)->where('date', $d['date'])->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->get()
            ->first(fn (StudyItem $o) => Resolver::overlap($d['start_time'], $d['end_time'], $o->start_time, $o->end_time));
        if ($clash) {
            throw ValidationException::withMessages(['start_time' => ["این زمان با «{$clash->title}» ({$clash->start_time} تا {$clash->end_time}) هم‌پوشانی دارد."]]);
        }
    }

    private function minutes(string $hhmm): int
    {
        return (int) substr($hhmm, 0, 2) * 60 + (int) substr($hhmm, 3, 2);
    }

    private function hhmm(int $min): string
    {
        return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    }
}
