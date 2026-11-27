<?php

namespace Database\Seeders;

use App\Models\School;
use App\Modules\Workflow\Models\Flow;
use App\Modules\Workflow\Models\Form;
use App\Modules\Workflow\Models\Permit;
use Illuminate\Database\Seeder;

/**
 * فرم‌ها و فرآیندهای نمونه برای گردش کار (فقط توسعه).
 * اجرا: php artisan db:seed --class=WorkflowTestSeeder
 */
class WorkflowTestSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        $deputyFlow = Flow::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'title' => 'تأیید معاون'], ['steps' => [['title' => 'تأیید معاون', 'approver_type' => 'role', 'approver' => 'deputy']]]);
        $twoStep = Flow::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'title' => 'تأیید معاون و مدیر'], ['steps' => [
            ['title' => 'تأیید معاون', 'approver_type' => 'role', 'approver' => 'deputy'], ['title' => 'تأیید مدیر', 'approver_type' => 'role', 'approver' => 'admin'],
        ]]);

        Form::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'title' => 'درخواست مرخصی'], [
            'kind' => 'leave', 'flow_id' => $twoStep->id, 'description' => 'پس از تأیید نهایی، مرخصی خودکار در پروندهٔ کارمند ثبت می‌شود.',
            'fields' => [
                ['key' => 'leave_type', 'label' => 'نوع مرخصی', 'type' => 'select', 'required' => true, 'options' => ['annual', 'sick', 'unpaid', 'mission', 'late', 'other']],
                ['key' => 'starts_on', 'label' => 'از تاریخ', 'type' => 'date', 'required' => true], ['key' => 'ends_on', 'label' => 'تا تاریخ', 'type' => 'date', 'required' => true],
                ['key' => 'reason', 'label' => 'دلیل', 'type' => 'textarea', 'required' => false],
            ],
        ]);
        Form::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'title' => 'درخواست تجهیزات'], [
            'kind' => 'general', 'flow_id' => $deputyFlow->id,
            'fields' => [['key' => 'item', 'label' => 'کالا', 'type' => 'text', 'required' => true], ['key' => 'qty', 'label' => 'تعداد', 'type' => 'number', 'required' => true], ['key' => 'urgent', 'label' => 'فوری است', 'type' => 'checkbox', 'required' => false]],
        ]);

        Permit::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'title' => 'مجوز آموزش و پرورش'], ['number' => 'M-1403/55', 'issuer' => 'آموزش و پرورش', 'issued_on' => now()->subYear()->toDateString(), 'expires_on' => now()->addDays(25)->toDateString()]);
    }
}
