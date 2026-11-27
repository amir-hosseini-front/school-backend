<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Models\CampConsent;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\PortalData;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** خلاصه پنل: کارت‌های وضعیت، رویدادهای پیش‌رو و آخرین نمرات */
class OverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $students = PortalAccess::accessible();
        abort_if($students->isEmpty(), 403, 'حساب شما به پرونده دانش‌آموزی متصل نیست.');

        $student = PortalAccess::requireStudent($request->query('student_id'));
        $user = PortalAccess::user();

        $tasks = PortalData::tasks($student);
        $upcoming = [];

        foreach (array_slice($tasks['exams'], 0, 4) as $e) {
            $upcoming[] = ['kind' => 'exam', 'title' => $e['title'], 'at' => $e['starts_at'], 'meta' => $e['subject']];
        }

        $soon = now()->addDays(10);
        foreach ($tasks['homework'] as $h) {
            if (count($upcoming) >= 8) {
                break;
            }
            if (in_array($h['state'], ['submitted', 'reviewed'], true) || ! $h['due_at']) {
                continue;
            }
            if (now()->parse($h['due_at'])->lte($soon)) {
                $upcoming[] = ['kind' => 'homework', 'title' => $h['title'], 'at' => $h['due_at'], 'meta' => $h['subject']];
            }
        }

        $consents = CampConsent::where('student_id', $student->id)->get()->keyBy('camp_id');
        $camps = PortalData::campsFor($student)->where('status', 'published')->values()->map(fn ($c) => [
            'id' => $c->id,
            'title' => $c->title,
            'starts_at' => $c->starts_at?->toIso8601String(),
            'consent_deadline' => $c->consent_deadline?->format('Y-m-d'),
            'cost' => (float) $c->cost,
            'consent' => $consents->get($c->id)?->decision,
        ]);

        foreach ($camps->take(3) as $c) {
            $upcoming[] = ['kind' => 'camp', 'title' => $c['title'], 'at' => $c['starts_at'], 'meta' => 'اردو'];
        }

        usort($upcoming, fn ($a, $b) => strcmp((string) $a['at'], (string) $b['at']));

        $recent = array_map(fn ($r) => [
            'subject' => $r->subject,
            'title' => $r->exam_title,
            'score' => $r->score !== null ? (float) $r->score : null,
            'max_score' => (float) $r->max_score,
            'date' => $r->exam_date ? \Carbon\Carbon::parse($r->exam_date)->toDateString() : null,
        ], array_slice(PortalData::scoreRows($student, 5)->all(), 0, 5));

        return response()->json([
            'role' => PortalAccess::isManager() ? 'manager' : (PortalAccess::isGuardian() ? 'guardian' : 'student'),
            'students' => PortalData::studentsPayload($students),
            'student' => PortalData::studentBrief($student),
            'summary' => PortalData::summary($student, $user),
            'upcoming' => array_slice($upcoming, 0, 10),
            'recent_grades' => $recent,
            'camps' => $camps,
        ]);
    }
}
