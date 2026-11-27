<?php

namespace Database\Seeders;

use App\Models\School;
use App\Modules\Behavior\Models\BehaviorPlan;
use App\Modules\Behavior\Models\BehaviorPlanGoal;
use App\Modules\Behavior\Models\BehaviorRecord;
use App\Modules\Behavior\Models\BehaviorType;
use App\Modules\Behavior\Models\CounselingCase;
use App\Modules\Behavior\Models\CounselingSession;
use App\Modules\Behavior\Models\GuardianContact;
use App\Modules\Behavior\Models\SupportAction;
use App\Modules\Students\Models\Student;
use App\Modules\Staff\Models\Staff;
use Illuminate\Database\Seeder;

/**
 * داده نمونه برای ماژول انضباط و مشاوره (فقط توسعه).
 * اجرا: php artisan db:seed --class=BehaviorTestSeeder
 */
class BehaviorTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        $student = Student::withoutGlobalScopes()->where('school_id', $sid)->where('status', 'active')->first();
        $staff = Staff::withoutGlobalScopes()->where('school_id', $sid)->first();

        if (! $student) {
            return;
        }

        $types = [
            ['name' => 'تشویق و تقدیر', 'kind' => 'praise', 'points' => 5, 'severity' => 1, 'sort_order' => 1],
            ['name' => 'تذکر شفاهی', 'kind' => 'warning', 'points' => -2, 'severity' => 2, 'sort_order' => 2],
            ['name' => 'تخلف انضباطی', 'kind' => 'violation', 'points' => -5, 'severity' => 4, 'sort_order' => 3],
            ['name' => 'یادداشت مثبت', 'kind' => 'note', 'points' => 2, 'severity' => 1, 'sort_order' => 4],
        ];

        $byName = [];
        foreach ($types as $t) {
            $byName[$t['name']] = BehaviorType::withoutGlobalScopes()->firstOrCreate(
                ['school_id' => $sid, 'name' => $t['name']],
                $t + ['is_active' => true],
            );
        }

        BehaviorRecord::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'title' => 'همکاری خوب در کار گروهی'],
            [
                'type_id' => $byName['تشویق و تقدیر']->id,
                'kind' => 'praise',
                'occurred_on' => now()->subDays(4)->toDateString(),
                'description' => 'در پروژه گروهی نقش فعالی داشت.',
                'points' => 5,
                'visible_to_guardian' => true,
                'is_confidential' => false,
                'staff_id' => $staff?->id,
            ],
        );

        BehaviorRecord::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'title' => 'بی‌توجهی در کلاس'],
            [
                'type_id' => $byName['تذکر شفاهی']->id,
                'kind' => 'warning',
                'occurred_on' => now()->subDays(2)->toDateString(),
                'description' => 'در دو جلسه متوالی تمرکز کافی نداشت.',
                'points' => -2,
                'visible_to_guardian' => true,
                'is_confidential' => false,
                'staff_id' => $staff?->id,
            ],
        );

        $case = CounselingCase::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'title' => 'افت تمرکز و انگیزه'],
            [
                'counselor_id' => $staff?->id,
                'reason' => 'گزارش معلم درباره کاهش مشارکت کلاسی',
                'status' => 'open',
                'opened_on' => now()->subDays(10)->toDateString(),
            ],
        );

        if ($case->wasRecentlyCreated) {
            CounselingSession::create([
                'school_id' => $sid,
                'case_id' => $case->id,
                'counselor_id' => $staff?->id,
                'session_at' => now()->subDays(8),
                'duration_minutes' => 30,
                'notes' => 'یادداشت محرمانه: بررسی شرایط خانه و خواب.',
                'result' => 'قرار شد برنامه مطالعه هفتگی تنظیم شود.',
                'follow_up_on' => now()->addDays(7)->toDateString(),
            ]);
        }

        $plan = BehaviorPlan::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'title' => 'برنامه بهبود تمرکز'],
            [
                'case_id' => $case->id,
                'description' => 'تمرین‌های کوتاه تمرکز و ثبت روزانه',
                'start_on' => now()->subDays(7)->toDateString(),
                'end_on' => now()->addDays(30)->toDateString(),
                'status' => 'active',
                'visible_to_guardian' => true,
            ],
        );

        if ($plan->wasRecentlyCreated) {
            BehaviorPlanGoal::create([
                'school_id' => $sid, 'plan_id' => $plan->id,
                'title' => 'انجام تکالیف تا شب قبل', 'progress' => 40, 'status' => 'in_progress',
                'due_on' => now()->addDays(14)->toDateString(),
            ]);
            BehaviorPlanGoal::create([
                'school_id' => $sid, 'plan_id' => $plan->id,
                'title' => 'مشارکت حداقل یک‌بار در هر جلسه', 'progress' => 20, 'status' => 'in_progress',
                'due_on' => now()->addDays(21)->toDateString(),
            ]);
        }

        SupportAction::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'title' => 'جلسه آموزش روش مطالعه'],
            [
                'case_id' => $case->id,
                'kind' => 'educational',
                'description' => 'یک جلسه یک‌ساعته با مشاور',
                'performed_on' => now()->subDays(5)->toDateString(),
                'result' => 'دانش‌آموز روش مطالعه را تمرین کرد.',
            ],
        );

        GuardianContact::withoutGlobalScopes()->firstOrCreate(
            ['school_id' => $sid, 'student_id' => $student->id, 'summary' => 'هماهنگی برای جلسه مشاوره'],
            [
                'staff_id' => $staff?->id,
                'channel' => 'phone',
                'contacted_at' => now()->subDays(6),
                'guardian_notified' => false,
            ],
        );
    }
}
