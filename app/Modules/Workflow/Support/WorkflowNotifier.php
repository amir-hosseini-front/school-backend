<?php

namespace App\Modules\Workflow\Support;

use App\Modules\Platform\Support\Inbox;

/** اعلان درون‌برنامه برای رویدادهای گردش کار (از طریق صندوق اعلان ماژول ۲۱؛ بدون آن بی‌صدا رد می‌شود). */
final class WorkflowNotifier
{
    /** @param int[] $userIds */
    public static function users(?int $schoolId, array $userIds, string $title, ?string $body = null, ?string $link = null): void
    {
        if (! $schoolId || ! $userIds) {
            return;
        }
        if (class_exists(Inbox::class)) {
            Inbox::send($schoolId, $userIds, $title, $body, $link, 'workflow');
        }
    }
}
