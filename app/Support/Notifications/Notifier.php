<?php

namespace App\Support\Notifications;

/** صف‌کردن اعلان؛ با dedupe_key از ارسال تکراری جلوگیری می‌شود. */
final class Notifier
{
    /** @return bool آیا اعلان جدیدی ساخته شد؟ */
    public static function queue(array $data): bool
    {
        if (! empty($data['dedupe_key']) && NotificationOutbox::where('dedupe_key', $data['dedupe_key'])->exists()) {
            return false;
        }

        NotificationOutbox::create($data);

        return true;
    }
}
