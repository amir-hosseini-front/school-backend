<?php

namespace App\Console\Commands;

use App\Modules\Security\Support\BackupService;
use App\Modules\Security\Support\SessionTracker;
use App\Modules\Security\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SecurityPrune extends Command
{
    protected $signature = 'security:prune';

    protected $description = 'سیاست نگهداری داده: پاک‌سازی سوابق قدیمی، نشست‌های منقضی و مجوزهای تمام‌شده';

    public function handle(): int
    {
        $global = Settings::global()['retention'];
        $schoolIds = DB::table('schools')->pluck('id')->all();
        $logs = $events = $runs = 0;

        foreach (array_merge([null], $schoolIds) as $sid) {
            $r = Settings::for($sid)['retention'];
            $logs += DB::table('security_login_logs')->where(fn ($q) => $sid ? $q->where('school_id', $sid) : $q->whereNull('school_id'))->where('created_at', '<', now()->subDays((int) $r['login_logs_days']))->delete();
            $events += DB::table('security_events')->where(fn ($q) => $sid ? $q->where('school_id', $sid) : $q->whereNull('school_id'))->where('created_at', '<', now()->subDays((int) $r['events_days']))->delete();

            if ($sid && Schema::hasTable('report_runs')) {
                $old = DB::table('report_runs')->where('school_id', $sid)->where('generated_at', '<', now()->subDays((int) $r['report_runs_days']))->get(['id', 'path']);
                foreach ($old as $o) {
                    if ($o->path) {
                        Storage::disk('local')->delete($o->path);
                    }
                }
                $runs += DB::table('report_runs')->whereIn('id', $old->pluck('id')->all() ?: [0])->delete();
            }
        }

        // توکن‌های منقضی و نشست‌های بی‌توکن
        if (Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            $ids = DB::table('personal_access_tokens')->whereNotNull('expires_at')->where('expires_at', '<', now())->pluck('id')->all();
            SessionTracker::revokeTokens($ids, 'expired');
        }
        DB::table('security_sessions')->whereNull('ended_at')->whereNotNull('token_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('personal_access_tokens')->whereColumn('personal_access_tokens.id', 'security_sessions.token_id'))
            ->update(['ended_at' => now(), 'end_reason' => 'expired', 'updated_at' => now()]);
        $sess = DB::table('security_sessions')->whereNotNull('ended_at')->where('ended_at', '<', now()->subDays((int) $global['sessions_days']))->delete();

        // مجوزهای موقت تمام‌شده (۳۰ روز پس از پایان)
        $cut = now()->subDays(30);
        $grants = DB::table('security_confidential_grants')->where('expires_at', '<', $cut)->delete() + DB::table('security_support_grants')->where('expires_at', '<', $cut)->delete();

        $backups = BackupService::prune();
        $this->info("سوابق ورود: $logs | رویدادها: $events | نشست‌ها: $sess | خروجی گزارش‌ها: $runs | مجوزها: $grants | پشتیبان‌ها: $backups");

        return self::SUCCESS;
    }
}
