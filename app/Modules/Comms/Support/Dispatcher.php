<?php

namespace App\Modules\Comms\Support;

use App\Models\School;
use App\Modules\Comms\Models\Broadcast;
use App\Modules\Comms\Models\Delivery;
use App\Support\Notifications\NotificationOutbox;
use Illuminate\Support\Facades\DB;

/** ارسال اطلاعیه: ساخت تحویل‌ها (درون‌برنامه) و صف پیامک/ایمیل با رعایت ساعات مجاز */
final class Dispatcher
{
    public static function send(Broadcast $b): int
    {
        return DB::transaction(function () use ($b) {
            // قفل ردیف: ارسال دستی و زمان‌بندی‌شده همزمان دوبار اجرا نشوند
            $b = Broadcast::withoutGlobalScopes()->whereKey($b->id)->lockForUpdate()->first();
            if (! $b || ! in_array($b->status, ['draft', 'scheduled'], true)) {
                return 0;
            }

            $sid = (int) $b->school_id;
            $setting = Settings::for($sid);
            $schoolName = School::find($sid)?->name ?? '';
            $channels = array_values(array_intersect($b->channels ?? [], ['inapp', 'sms', 'email']));
            $recipients = Audience::resolve($sid, $b->audience ?? []);
            $urgent = $b->category === 'urgent';
            $available = Settings::nextAllowed($setting, now(), $urgent);

            // تنظیمات اعلان کاربر (پنل والدین/دانش‌آموز)؛ اعلان فوری از آن معاف است
            $portalCategory = null;
            if (! $urgent && class_exists(\App\Modules\Portal\Support\Prefs::class)) {
                $portalCategory = \App\Modules\Portal\Support\Prefs::categoryFor((string) $b->category);
            }

            foreach ($recipients as $r) {
                $title = Renderer::render($b->title, $r, $schoolName);
                $body = Renderer::render($b->body, $r, $schoolName);

                foreach ($channels as $ch) {
                    $d = ['status' => 'skipped', 'note' => null, 'outbox_id' => null];

                    if ($portalCategory && ! \App\Modules\Portal\Support\Prefs::allows($r['user_id'] ?? null, $portalCategory, $ch)) {
                        $d['note'] = 'طبق تنظیمات اعلان کاربر غیرفعال است';
                    } elseif ($ch === 'inapp') {
                        if ($r['user_id']) {
                            $d['status'] = 'sent';
                        } else {
                            $d['note'] = 'حساب کاربری ندارد';
                        }
                    } elseif ($ch === 'sms') {
                        if (! $setting->sms_enabled) {
                            $d['note'] = 'پیامک غیرفعال است';
                        } elseif (empty($r['mobile'])) {
                            $d['note'] = 'شماره موبایل ندارد';
                        } elseif (! $r['receive_sms']) {
                            $d['note'] = 'دریافت پیامک را غیرفعال کرده است';
                        } else {
                            $d = self::queueOutbox($sid, $r, 'sms', $title, $body, "cb:{$b->id}:sms:{$r['type']}{$r['id']}", $available);
                        }
                    } elseif ($ch === 'email') {
                        if (! $setting->email_enabled) {
                            $d['note'] = 'ایمیل غیرفعال است';
                        } elseif (empty($r['email'])) {
                            $d['note'] = 'ایمیل ندارد';
                        } else {
                            $d = self::queueOutbox($sid, $r, 'email', $title, $body, "cb:{$b->id}:email:{$r['type']}{$r['id']}", $available);
                        }
                    }

                    (new Delivery())->forceFill([
                        'school_id' => $sid, 'broadcast_id' => $b->id, 'recipient_type' => $r['type'], 'recipient_id' => $r['id'],
                        'user_id' => $r['user_id'], 'recipient_name' => $r['name'], 'channel' => $ch, 'status' => $d['status'],
                        'outbox_id' => $d['outbox_id'], 'title' => $title, 'body' => $body, 'note' => $d['note'],
                    ])->save();
                }
            }

            $b->forceFill(['status' => 'sent', 'sent_at' => now(), 'recipients_count' => count($recipients)])->save();

            return count($recipients);
        });
    }

    /** پیامک تکی (مثلاً اعلان رزرو جلسه) */
    public static function sms(int $schoolId, string $type, int $id, ?string $name, ?string $mobile, string $subject, string $body, string $dedupe, bool $urgent = false): void
    {
        if (! $mobile) {
            return;
        }
        $setting = Settings::for($schoolId);
        if (! $setting->sms_enabled) {
            return;
        }
        self::queueOutbox($schoolId, ['type' => $type, 'id' => $id, 'name' => $name, 'mobile' => $mobile, 'email' => null], 'sms', $subject, $body, $dedupe, Settings::nextAllowed($setting, now(), $urgent));
    }

    /** @return array{status:string, note:?string, outbox_id:?int} */
    private static function queueOutbox(int $sid, array $r, string $channel, string $title, string $body, string $dedupe, $available): array
    {
        $existing = NotificationOutbox::withoutGlobalScopes()->where('school_id', $sid)->where('dedupe_key', $dedupe)->first();
        if ($existing) {
            return ['status' => 'pending', 'note' => 'قبلاً در صف بوده', 'outbox_id' => $existing->id];
        }

        $row = new NotificationOutbox();
        $row->forceFill([
            'school_id' => $sid, 'channel' => $channel, 'recipient_type' => $r['type'], 'recipient_id' => $r['id'], 'recipient_name' => $r['name'],
            'recipient_mobile' => $r['mobile'] ?? null, 'recipient_email' => $r['email'] ?? null, 'subject' => mb_substr($title, 0, 150),
            'body' => $body, 'status' => 'pending', 'topic' => 'comms', 'dedupe_key' => $dedupe,
            'available_at' => $available->gt(now()) ? $available : null,
        ])->save();

        return ['status' => 'pending', 'note' => $available->gt(now()) ? 'به‌دلیل ساعات مجاز ارسال به تعویق افتاد' : null, 'outbox_id' => $row->id];
    }
}
