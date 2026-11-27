<?php

namespace App\Modules\Reports\Support;

use App\Modules\Reports\Models\ReportRun;
use App\Modules\Reports\Models\ReportSchedule;
use App\Support\Tenancy\SchoolContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/** اجرای گزارش‌های زمان‌بندی‌شده و اعلان به گیرندگان */
final class ScheduleRunner
{
    public static function due(ReportSchedule $s, ?Carbon $now = null): bool
    {
        $now ??= now();
        if (! $s->is_active || $now->hour < (int) $s->send_hour) {
            return false;
        }
        if ($s->last_run_at && $s->last_run_at->toDateString() >= $now->toDateString()) {
            return false;
        }

        return match ($s->frequency) {
            'daily' => true,
            'weekly' => (int) $now->dayOfWeekIso === (int) $s->weekday,
            'monthly' => (int) $now->day === min((int) $s->month_day, $now->daysInMonth),
            default => false,
        };
    }

    /** بازهٔ نسبی (period_days) را به from/to تبدیل می‌کند */
    public static function resolveFilters(ReportSchedule $s): array
    {
        $f = $s->filters ?? [];
        if (! empty($f['period_days'])) {
            $days = max(1, min(366, (int) $f['period_days']));
            $f['to'] = Carbon::today()->toDateString();
            $f['from'] = Carbon::today()->subDays($days - 1)->toDateString();
        }
        unset($f['period_days']);

        return $f;
    }

    public static function execute(ReportSchedule $s): ?ReportRun
    {
        return SchoolContext::runAs((int) $s->school_id, function () use ($s) {
            try {
                $result = ReportEngine::run($s->report_key, self::resolveFilters($s));
                $run = self::store($result, $s->report_key, $s->filters ?? [], $s->recipient_user_ids ?? [], (int) $s->id);

                $s->forceFill(['last_run_at' => now(), 'last_status' => 'ok', 'last_error' => null])->save();
                self::notify($s, $run, $result);

                return $run;
            } catch (\Throwable $e) {
                report($e);
                $s->forceFill(['last_run_at' => now(), 'last_status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 300)])->save();

                return null;
            }
        });
    }

    /** ذخیرهٔ نتیجه به‌صورت CSV روی دیسک خصوصی */
    public static function store(array $result, string $key, array $filters, array $recipients, ?int $scheduleId): ReportRun
    {
        $sid = ReportEngine::sid();
        $path = 'reports/'.$sid.'/'.Exporter::filename($result['title'], 'csv');
        Storage::disk('local')->put($path, Exporter::csv($result));

        $run = new ReportRun([
            'schedule_id' => $scheduleId, 'report_key' => $key, 'title' => $result['title'], 'filters' => $filters,
            'row_count' => count($result['rows']), 'summary' => $result['summary'], 'path' => $path, 'recipient_user_ids' => $recipients,
        ]);
        $run->school_id = $sid;
        $run->generated_at = now();
        $run->save();

        return $run;
    }

    private static function notify(ReportSchedule $s, ReportRun $run, array $result): void
    {
        if (! class_exists(\App\Modules\Workflow\Support\WorkflowNotifier::class)) {
            return;
        }

        $lines = collect($result['summary'])->take(3)->map(fn ($x) => $x['label'].': '.$x['value'])->implode(' | ');
        \App\Modules\Workflow\Support\WorkflowNotifier::users(
            (int) $s->school_id, $s->recipient_user_ids ?? [],
            'گزارش آماده است: '.$s->name,
            'گزارش «'.$result['title'].'» با '.count($result['rows']).' ردیف تولید شد.'.($lines ? ' '.$lines : '').' برای دریافت فایل به بخش گزارش‌های ارسالی بروید.'
        );
    }
}
