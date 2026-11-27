<?php

namespace App\Modules\Classbook\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classbook\Models\ClassSession;
use App\Modules\Classbook\Models\CurriculumItem;
use App\Modules\Classbook\Support\ClassbookAccess;
use App\Modules\Structure\Models\Classroom;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /** گزارش جلسات برگزارشده و برگزارنشده */
    public function sessions(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'classroom_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
        ]);

        $query = ClassSession::query()->with(['classroom:id,name', 'subject:id,name', 'staff:id,first_name,last_name']);

        if (! ClassbookAccess::isManager()) {
            $query->where('staff_id', ClassbookAccess::staffId() ?? 0);
        } elseif ($request->filled('staff_id')) {
            $query->where('staff_id', $request->query('staff_id'));
        }
        if ($request->filled('classroom_id')) {
            $query->where('classroom_id', $request->query('classroom_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('session_date', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('session_date', '<=', $request->query('to'));
        }

        $all = $query->orderByDesc('session_date')->get();

        $byStaff = $all->groupBy('staff_id')->map(fn ($g) => [
            'staff_id' => $g->first()->staff_id,
            'staff_name' => $g->first()->staff?->full_name,
            'held' => $g->where('status', 'held')->count(),
            'not_held' => $g->where('status', 'not_held')->count(),
        ])->values();

        $notHeld = $all->where('status', 'not_held')->take(200)->values()->map(fn ($s) => [
            'id' => $s->id,
            'date' => $s->session_date->format('Y-m-d'),
            'classroom' => $s->classroom?->name,
            'subject' => $s->subject?->name,
            'staff_name' => $s->staff?->full_name,
            'reason' => $s->not_held_reason,
        ]);

        return response()->json([
            'totals' => ['held' => $all->where('status', 'held')->count(), 'not_held' => $all->where('status', 'not_held')->count()],
            'by_staff' => $byStaff,
            'not_held' => $notHeld,
        ]);
    }

    /** مقایسه درس تدریس‌شده با برنامه مصوب برای یک کلاس و درس */
    public function progress(Request $request): JsonResponse
    {
        $school = SchoolContext::id();

        $data = $request->validate([
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $school)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $school)],
        ]);

        abort_unless(ClassbookAccess::teachesClassroom((int) $data['classroom_id'], (int) $data['subject_id']), 403, 'این کلاس و درس به شما تخصیص داده نشده است.');

        $classroom = Classroom::findOrFail($data['classroom_id']);

        $items = CurriculumItem::where('academic_year_id', $classroom->academic_year_id)
            ->where('grade_id', $classroom->grade_id)
            ->where('subject_id', $data['subject_id'])
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'title', 'sort_order']);

        $sessions = ClassSession::where('classroom_id', $classroom->id)
            ->where('subject_id', $data['subject_id'])
            ->orderBy('session_date')
            ->get(['id', 'status', 'session_date', 'curriculum_item_id']);

        $held = $sessions->where('status', 'held');
        $firstTaught = $held->whereNotNull('curriculum_item_id')->groupBy('curriculum_item_id')
            ->map(fn ($g) => $g->first()->session_date->format('Y-m-d'));

        $rows = $items->map(fn ($i) => [
            'id' => $i->id,
            'title' => $i->title,
            'covered' => $firstTaught->has($i->id),
            'covered_on' => $firstTaught->get($i->id),
        ])->values();

        return response()->json([
            'items' => $rows,
            'planned' => $rows->count(),
            'covered' => $rows->where('covered', true)->count(),
            'sessions_held' => $held->count(),
            'sessions_not_held' => $sessions->where('status', 'not_held')->count(),
            // جلسه‌های برگزارشده‌ای که به هیچ سرفصل مصوبی وصل نشده‌اند
            'off_plan' => $held->whereNull('curriculum_item_id')->count(),
        ]);
    }
}
