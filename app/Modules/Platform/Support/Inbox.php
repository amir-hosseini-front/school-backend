<?php

namespace App\Modules\Platform\Support;

use App\Models\User;
use App\Support\Notifications\NotificationOutbox;
use Illuminate\Support\Facades\DB;

/** ارسال اعلان به کاربران طبق ترجیحاتشان: درون‌برنامه (زنگوله) و پیامک (از طریق صف notification_outbox) */
final class Inbox
{
    /** @param int[] $userIds */
    public static function send(?int $schoolId, array $userIds, string $title, ?string $body = null, ?string $link = null, ?string $topic = null): int
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if (! $userIds) {
            return 0;
        }

        try {
            $prefs = DB::table('platform_notification_prefs')->whereIn('user_id', $userIds)->get()->keyBy('user_id');
            $users = User::query()->whereIn('id', $userIds)->get(['id', 'name', 'mobile', 'school_id'])->keyBy('id');
            $rows = [];
            foreach ($userIds as $uid) {
                $p = $prefs[$uid] ?? null;
                if (! $p || $p->in_app) {
                    $rows[] = ['school_id' => $schoolId, 'user_id' => $uid, 'title' => mb_substr($title, 0, 150), 'body' => $body, 'link' => $link, 'topic' => $topic, 'created_at' => now()];
                }
                $u = $users[$uid] ?? null;
                if ($u && $u->mobile && $schoolId && (! $p || $p->sms) && in_array($topic, (array) config('platform.sms_topics'), true)) {
                    NotificationOutbox::withoutGlobalScopes()->create([
                        'school_id' => $schoolId, 'channel' => 'sms', 'recipient_type' => 'user', 'recipient_id' => $uid, 'recipient_name' => $u->name,
                        'recipient_mobile' => $u->mobile, 'subject' => mb_substr($title, 0, 150), 'body' => $title.($body ? ': '.$body : ''), 'status' => 'pending',
                        'topic' => $topic, 'dedupe_key' => 'inbox:'.$uid.':'.md5($title.$body.now()->format('YmdHi')),
                    ]);
                }
            }
            if ($rows) {
                DB::table('platform_notifications')->insert($rows);
            }

            return count($rows);
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }
}
