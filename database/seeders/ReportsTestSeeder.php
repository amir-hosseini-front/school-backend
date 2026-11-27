<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\User;
use App\Modules\Reports\Models\ReportKpi;
use App\Modules\Reports\Models\ReportSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * شاخص‌های عملکرد و یک گزارش زمان‌بندی‌شدهٔ نمونه (فقط توسعه).
 * اجرا: php artisan db:seed --class=ReportsTestSeeder
 */
class ReportsTestSeeder extends Seeder
{
    public function run(): void
    {
        Model::unguard();

        $school = School::firstOrCreate(['code' => 'demo'], ['name' => 'مدرسه نمونه']);
        $sid = $school->id;

        $kpis = [
            ['درصد حضور دانش‌آموزان', 'attendance_rate_30d', 'gte', 95, 90, 1],
            ['میانگین نمرات', 'avg_score_90d', 'gte', 15, 13, 2],
            ['غیبت غیرموجه ماهانه', 'unexcused_absences_30d', 'lte', 10, 25, 3],
            ['تحویل تکالیف', 'homework_delivery_30d', 'gte', 85, 70, 4],
            ['وصول شهریه', 'fee_collection_rate', 'gte', 80, 60, 5],
        ];
        foreach ($kpis as [$name, $metric, $cmp, $target, $warn, $order]) {
            ReportKpi::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'name' => $name], [
                'metric' => $metric, 'comparator' => $cmp, 'target' => $target, 'warn_threshold' => $warn, 'is_active' => true, 'sort_order' => $order,
            ]);
        }

        $user = User::where('school_id', $sid)->orderBy('id')->first();
        if ($user) {
            ReportSchedule::withoutGlobalScopes()->firstOrCreate(['school_id' => $sid, 'name' => 'گزارش هفتگی غیبت‌های پرتکرار'], [
                'report_key' => 'frequent_absentees', 'filters' => ['period_days' => 7, 'min_absences' => 2], 'frequency' => 'weekly', 'weekday' => 6,
                'send_hour' => 7, 'recipient_user_ids' => [$user->id], 'is_active' => true, 'created_by' => $user->id,
            ]);
        }

        Model::reguard();
    }
}
