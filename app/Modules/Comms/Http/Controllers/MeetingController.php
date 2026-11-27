<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comms\Models\Meeting;
use App\Modules\Comms\Support\Actor;
use App\Modules\Comms\Support\Dispatcher;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Timetable\Support\Resolver;
use App\Support\Digits;
use App\Support\Jalali;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** ملاقات والدین و معلم: ایجاد نوبت، رزرو، لغو و ثبت صورت‌جلسه و تصمیم‌ها */
class MeetingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = Actor::current();
        $from = $request->query('from', now()->subDays(30)->toDateString());
        $to = $request->query('to', now()->addDays(90)->toDateString());

        $base = Meeting::whereBetween('date', [$from, $to])->orderBy('date')->orderBy('start_time');

        if ($actor->staff && ! $actor->manager) {
            $rows = $base->where('staff_id', $actor->staff->id)->get();
            $available = collect();
        } elseif ($actor->manager) {
            $rows = $base->when($request->filled('staff_id'), fn ($q) => $q->where('staff_id', $request->query('staff_id')))->get();
            $available = collect();
        } else {
            // ولی: نوبت‌های آزاد معلم‌های فرزندان + نوبت‌های خودش
            $guardianId = $actor->guardian?->id;
            abort_unless($guardianId, 403, 'فقط ولی دانش‌آموز می‌تواند نوبت ملاقات بگیرد.');
            $mine = Meeting::where('guardian_id', $guardianId)->whereBetween('date', [$from, $to])->orderBy('date')->orderBy('start_time')->get();
            $teacherIds = $actor->myStudents()->flatMap(fn ($s) => \App\Modules\Staff\Models\TeachingAssignment::whereIn('classroom_id', $s->classroomIds() ?: [0])->pluck('staff_id'))->unique()->values();
            $available = Meeting::where('status', 'open')->whereIn('staff_id', $teacherIds)->where('date', '>=', now()->toDateString())->orderBy('date')->orderBy('start_time')->get();
            $rows = $mine;
        }

        $staff = Staff::whereIn('id', $rows->pluck('staff_id')->merge($available->pluck('staff_id'))->unique())->get()->keyBy('id');
        $students = Student::whereIn('id', $rows->pluck('student_id')->filter()->unique())->get()->keyBy('id');
        $guardians = Guardian::whereIn('id', $rows->pluck('guardian_id')->filter()->unique())->get()->keyBy('id');

        $shape = fn (Meeting $m) => $m->toArray() + [
            'staff_name' => $staff->get($m->staff_id)?->full_name,
            'student_name' => $m->student_id ? ($students->get($m->student_id)?->full_name) : null,
            'guardian_name' => $m->guardian_id ? ($guardians->get($m->guardian_id)?->full_name) : null,
        ];

        return response()->json(['data' => $rows->map($shape)->values(), 'available' => $available->map($shape)->values()]);
    }

    /** ساخت نوبت‌های پیاپی در یک روز: مثلاً ۱۶:۰۰ تا ۱۸:۰۰ با نوبت‌های ۱۵ دقیقه‌ای */
    public function storeSlots(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $actor = Actor::current();
        foreach (['from', 'to'] as $k) {
            $request->merge([$k => Digits::toLatin((string) $request->input($k))]);
        }
        $d = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
            'from' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'to' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'duration' => ['required', 'integer', 'min:10', 'max:120'],
            'mode' => ['required', Rule::in(['in_person', 'online'])],
            'location' => ['nullable', 'string', 'max:200'],
            'staff_id' => ['nullable', 'integer'],
        ]);
        $staffId = $actor->manager ? ($d['staff_id'] ?? $actor->staff?->id) : $actor->staff?->id;
        abort_unless($staffId, 422, 'معلم مشخص نیست.');
        if ($d['to'] <= $d['from']) {
            throw ValidationException::withMessages(['to' => ['ساعت پایان باید بعد از شروع باشد.']]);
        }

        $existing = Meeting::where('staff_id', $staffId)->where('date', $d['date'])->where('status', '!=', 'cancelled')->get();
        $created = 0;
        $cursor = $this->min($d['from']);
        while ($cursor + $d['duration'] <= $this->min($d['to'])) {
            $s = $this->hhmm($cursor);
            $e = $this->hhmm($cursor + $d['duration']);
            if (! $existing->contains(fn ($m) => Resolver::overlap($s, $e, $m->start_time, $m->end_time))) {
                $m = new Meeting();
                $m->fill(['date' => $d['date'], 'start_time' => $s, 'end_time' => $e, 'mode' => $d['mode'], 'location' => $d['location'] ?? null, 'status' => 'open']);
                $m->staff_id = $staffId;
                $m->created_by = Auth::id();
                $m->save();
                $created++;
            }
            $cursor += $d['duration'];
        }

        return response()->json(['created' => $created], 201);
    }

    /** رزرو: ولی برای فرزند خودش؛ معلم/مدیر به‌نمایندگی از ولی */
    public function book(Request $request, int $id): JsonResponse
    {
        $actor = Actor::current();
        $m = Meeting::findOrFail($id);
        $d = $request->validate(['student_id' => ['required', 'integer'], 'guardian_id' => ['nullable', 'integer'], 'purpose' => ['nullable', 'string', 'max:300']]);
        abort_unless($m->status === 'open', 422, 'این نوبت دیگر آزاد نیست.');
        abort_unless(Carbon::parse($m->date->toDateString().' '.$m->start_time)->isFuture(), 422, 'زمان این نوبت گذشته است.');

        $student = Student::findOrFail($d['student_id']);
        if ($actor->guardian) {
            abort_unless($actor->myStudents()->contains('id', $student->id), 403, 'این دانش‌آموز از فرزندان شما نیست.');
            abort_unless($actor->staffTeachesMyStudents((int) $m->staff_id), 403, 'این معلم، معلم فرزندان شما نیست.');
            $guardianId = $actor->guardian->id;
        } else {
            abort_unless($actor->manager || ($actor->staff && (int) $actor->staff->id === (int) $m->staff_id), 403);
            $guardianId = (int) ($d['guardian_id'] ?? 0);
            abort_unless($guardianId && $student->guardians()->where('guardians.id', $guardianId)->exists(), 422, 'ولی انتخابی، ولی این دانش‌آموز نیست.');
        }

        $m->forceFill(['status' => 'booked', 'student_id' => $student->id, 'guardian_id' => $guardianId, 'purpose' => $d['purpose'] ?? null, 'booked_at' => now()])->save();
        $this->notify($m, 'رزرو شد');

        return response()->json($m);
    }

    public function cancel(int $id): JsonResponse
    {
        $actor = Actor::current();
        $m = Meeting::findOrFail($id);
        abort_if($m->status === 'done', 422, 'جلسه برگزارشده قابل لغو نیست.');

        if ($actor->guardian) {
            abort_unless((int) $m->guardian_id === (int) $actor->guardian->id, 403);
            $this->notify($m, 'توسط ولی لغو شد');
            $m->forceFill(['status' => 'open', 'student_id' => null, 'guardian_id' => null, 'purpose' => null, 'booked_at' => null])->save(); // نوبت دوباره آزاد می‌شود
        } else {
            abort_unless($actor->manager || ($actor->staff && (int) $actor->staff->id === (int) $m->staff_id), 403);
            if ($m->status === 'booked') {
                $this->notify($m, 'توسط معلم لغو شد');
            }
            $m->forceFill(['status' => 'cancelled'])->save();
        }

        return response()->json($m);
    }

    /** ثبت صورت‌جلسه و تصمیم‌ها؛ جلسه «برگزارشده» می‌شود */
    public function minutes(Request $request, int $id): JsonResponse
    {
        $actor = Actor::current();
        $m = Meeting::findOrFail($id);
        abort_unless($actor->manager || ($actor->staff && (int) $actor->staff->id === (int) $m->staff_id), 403);
        abort_unless(in_array($m->status, ['booked', 'done'], true), 422, 'فقط برای جلسه رزروشده می‌توان صورت‌جلسه ثبت کرد.');

        $d = $request->validate(['minutes' => ['required', 'string', 'max:10000'], 'decisions' => ['nullable', 'string', 'max:5000']]);
        $m->forceFill(['minutes' => $d['minutes'], 'decisions' => $d['decisions'] ?? null, 'status' => 'done'])->save();

        return response()->json($m);
    }

    public function destroy(int $id): JsonResponse
    {
        $actor = Actor::current();
        $m = Meeting::findOrFail($id);
        abort_unless($actor->manager || ($actor->staff && (int) $actor->staff->id === (int) $m->staff_id), 403);
        abort_unless($m->status === 'open' || $m->status === 'cancelled', 422, 'نوبت رزروشده را ابتدا لغو کنید.');
        $m->delete();

        return response()->json(null, 204);
    }

    // ---------- ابزارها ----------
    private function notify(Meeting $m, string $what): void
    {
        $sid = (int) $m->school_id;
        $teacher = Staff::find($m->staff_id);
        $guardian = $m->guardian_id ? Guardian::find($m->guardian_id) : null;
        $when = Jalali::format(Carbon::parse($m->date)).' ساعت '.$m->start_time;
        $text = "جلسه ملاقات والدین و معلم ({$when}) {$what}.";

        $tag = "mt:{$m->id}:".md5($what.now()->timestamp);
        if ($teacher) {
            Dispatcher::sms($sid, 'staff', $teacher->id, $teacher->full_name, $teacher->mobile, 'جلسه ملاقات', $text, $tag.':t');
        }
        if ($guardian) {
            Dispatcher::sms($sid, 'guardian', $guardian->id, $guardian->full_name, $guardian->mobile, 'جلسه ملاقات', $text, $tag.':g');
        }
    }

    private function min(string $hhmm): int
    {
        return (int) substr($hhmm, 0, 2) * 60 + (int) substr($hhmm, 3, 2);
    }

    private function hhmm(int $m): string
    {
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }
}
