<?php

namespace App\Modules\Security\Support;

use App\Models\User;

/** اعلان درون‌برنامه از طریق اعلان‌رسان ماژول اداری (اگر موجود باشد) */
final class Notify
{
    public static function users(?int $schoolId, array $userIds, string $title, string $body): void
    {
        if (! $schoolId || ! $userIds) {
            return;
        }

        try {
            $workflow = \App\Modules\Workflow\Support\WorkflowNotifier::class;
            if (class_exists($workflow)) {
                $workflow::users($schoolId, array_values(array_unique($userIds)), $title, $body);
            } elseif (class_exists(\App\Modules\Platform\Support\Inbox::class)) {
                \App\Modules\Platform\Support\Inbox::send($schoolId, $userIds, $title, $body, '/security/account', 'security');
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function admins(int $schoolId, string $title, string $body): void
    {
        try {
            $ids = User::role('admin')->where('school_id', $schoolId)->pluck('id')->all();
        } catch (\Throwable) {
            return;
        }
        self::users($schoolId, $ids, $title, $body);
    }
}
