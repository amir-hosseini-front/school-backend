<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Workflow\Models\Permit;
use App\Modules\Workflow\Models\Task;
use App\Modules\Workflow\Support\WorkflowNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WorkflowRemind extends Command
{
    protected $signature = 'workflow:remind';

    protected $description = 'یادآوری وظایف عقب‌افتاده و مجوزهای رو‌به‌انقضا (در اعلان‌های درون‌برنامه)';

    public function handle(): int
    {
        $tasks = 0;
        $overdue = Task::withoutGlobalScopes()->where('status', '!=', 'done')->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->get();
        foreach ($overdue->groupBy('assignee_id') as $uid => $list) {
            if (! Cache::add('wf.remind.task.'.$uid, 1, now()->addDays(3))) {
                continue; // حداکثر هر ۳ روز یک‌بار برای هر نفر
            }
            WorkflowNotifier::users($list->first()->school_id, [(int) $uid], $list->count().' وظیفهٔ عقب‌افتاده دارید', $list->take(3)->pluck('title')->implode('، '), '/workflow/tasks');
            $tasks++;
        }

        $permits = 0;
        $soon = Permit::withoutGlobalScopes()->whereNotNull('expires_on')->whereDate('expires_on', '<=', now()->addDays(30)->toDateString())->get();
        foreach ($soon->groupBy('school_id') as $sid => $list) {
            if (! Cache::add('wf.remind.permit.'.$sid, 1, now()->addDays(7))) {
                continue;
            }
            try {
                $ids = User::query()->where('school_id', $sid)->where('is_active', true)->role(['admin', 'deputy'])->pluck('id')->all();
            } catch (\Throwable) {
                $ids = [];
            }
            WorkflowNotifier::users((int) $sid, $ids, $list->count().' مجوز در ۳۰ روز آینده منقضی می‌شود', $list->take(3)->pluck('title')->implode('، '), '/workflow/permits');
            $permits++;
        }
        $this->info("وظایف: $tasks | مجوزها: $permits");

        return self::SUCCESS;
    }
}
