<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Models\Camp;
use App\Modules\Portal\Models\CampConsent;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\PortalData;
use App\Modules\Portal\Support\PortalNotifier;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** اردوها، مدیریت ظرفیت و رضایت‌نامه الکترونیکی والدین */
class CampController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (PortalAccess::isManager()) {
            $camps = Camp::orderByDesc('starts_at')->limit(200)->get();
            $consents = CampConsent::whereIn('camp_id', $camps->pluck('id'))->get()->groupBy('camp_id');

            return response()->json(['data' => $camps->map(fn (Camp $c) => $this->payload($c, $consents->get($c->id, collect()), true))->values()]);
        }

        $students = PortalAccess::accessible();
        $camps = Camp::whereIn('status', ['published', 'closed'])
            ->where(function ($w) use ($students) {
                $w->whereNull('classroom_id')->orWhereIn('classroom_id', $students->pluck('current_classroom_id')->filter()->all());
            })
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get();

        $consents = CampConsent::whereIn('camp_id', $camps->pluck('id'))
            ->whereIn('student_id', $students->pluck('id'))
            ->get();

        $names = $students->pluck('full_name', 'id');

        return response()->json([
            'data' => $camps->map(fn (Camp $c) => $this->payload($c, $consents->where('camp_id', $c->id), false, $names))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $camp = new Camp($data);
        $camp->school_id = SchoolContext::id();
        $camp->status = 'draft';
        $camp->created_by = Auth::id();
        $camp->save();

        return response()->json($camp, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $camp = Camp::findOrFail($id);
        $camp->update($this->validated($request));

        return response()->json($camp->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        Camp::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    public function publish(int $id): JsonResponse
    {
        $camp = Camp::withCount('consents')->findOrFail($id);
        $camp->update(['status' => 'published']);
        PortalNotifier::campPublished($camp->fresh());

        return response()->json(['id' => $camp->id, 'status' => 'published']);
    }

    public function close(int $id): JsonResponse
    {
        $camp = Camp::findOrFail($id);
        $camp->update(['status' => 'closed']);

        return response()->json(['id' => $camp->id, 'status' => 'closed']);
    }

    /** فهرست شرکت‌کنندگان و وضعیت رضایت‌نامه هر دانش‌آموز */
    public function consents(int $id): JsonResponse
    {
        $camp = Camp::findOrFail($id);
        $students = $this->audience($camp);
        $rows = CampConsent::where('camp_id', $camp->id)->get()->keyBy('student_id');

        return response()->json([
            'camp' => $camp,
            'students' => $students->map(function (Student $s) use ($rows) {
                $c = $rows->get($s->id);

                return [
                    'student' => PortalData::studentBrief($s),
                    'decision' => $c?->decision ?? 'pending',
                    'signed_name' => $c?->signed_name,
                    'signed_at' => $c?->signed_at?->toIso8601String(),
                    'note' => $c?->note,
                ];
            })->values(),
            'summary' => [
                'total' => $students->count(),
                'approved' => $rows->where('decision', 'approved')->count(),
                'rejected' => $rows->where('decision', 'rejected')->count(),
            ],
        ]);
    }

    /** ثبت رضایت‌نامه یا مخالفت ولی (با امضای الکترونیکی ساده: نام + تاریخ + IP) */
    public function consent(Request $request, int $id): JsonResponse
    {
        $camp = Camp::findOrFail($id);
        abort_unless($camp->status === 'published', 422, 'این اردو برای ثبت رضایت‌نامه باز نیست.');
        if ($camp->consent_deadline && now()->startOfDay()->gt($camp->consent_deadline)) {
            abort(422, 'مهلت ثبت رضایت‌نامه تمام شده است.');
        }

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'decision' => ['required', Rule::in(CampConsent::DECISIONS)],
            'signed_name' => ['required', 'string', 'min:3', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'agree' => ['accepted'],
        ]);

        $student = PortalAccess::requireStudent((int) $data['student_id']);

        $consent = CampConsent::updateOrCreate(
            ['camp_id' => $camp->id, 'student_id' => $student->id],
            [
                'school_id' => $camp->school_id,
                'guardian_id' => PortalAccess::guardian()?->id,
                'user_id' => Auth::id(),
                'decision' => $data['decision'],
                'signed_name' => $data['signed_name'],
                'note' => $data['note'] ?? null,
                'ip' => $request->ip(),
                'signed_at' => now(),
            ],
        );

        return response()->json($consent->fresh(), 201);
    }

    // ---------- ابزارها ----------

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:200'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'consent_deadline' => ['nullable', 'date'],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', SchoolContext::id())],
            'grade_id' => ['nullable', Rule::exists('grades', 'id')->where('school_id', SchoolContext::id())],
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, Student> */
    private function audience(Camp $camp)
    {
        $q = Student::where('status', 'active');

        if ($camp->classroom_id) {
            $q->inClassroom((int) $camp->classroom_id);
        } elseif ($camp->grade_id) {
            $q->where('current_grade_id', $camp->grade_id);
        }

        return $q->orderBy('last_name')->get();
    }

    private function payload(Camp $c, $consents, bool $manager, $names = null): array
    {
        $approved = $consents->where('decision', 'approved')->count();
        $rejected = $consents->where('decision', 'rejected')->count();
        $total = $manager ? $this->audience($c)->count() : null;

        return [
            'id' => $c->id,
            'title' => $c->title,
            'description' => $c->description,
            'location' => $c->location,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'ends_at' => $c->ends_at?->toIso8601String(),
            'cost' => (float) $c->cost,
            'capacity' => $c->capacity,
            'consent_deadline' => $c->consent_deadline?->format('Y-m-d'),
            'status' => $c->status,
            'classroom_id' => $c->classroom_id,
            'grade_id' => $c->grade_id,
            'consents' => [
                'approved' => $approved,
                'rejected' => $rejected,
                'total' => $consents->count(),
                'audience' => $total,
            ],
            'my' => $consents->map(fn (CampConsent $x) => [
                'student_id' => $x->student_id,
                'student' => $names ? ($names[$x->student_id] ?? null) : null,
                'decision' => $x->decision,
                'signed_name' => $x->signed_name,
                'signed_at' => $x->signed_at?->toIso8601String(),
                'note' => $x->note,
            ])->values(),
        ];
    }
}
