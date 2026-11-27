<?php

namespace App\Modules\Security\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** ثبت رویدادهای امنیتی و سوابق ورود (هیچ‌وقت خطا پرتاب نمی‌کند) */
final class SecLog
{
    public static function event(string $event, string $severity = 'info', array $meta = [], ?int $userId = null, ?int $schoolId = null, ?string $subjectType = null, ?int $subjectId = null): void
    {
        try {
            $user = Auth::user();
            DB::table('security_events')->insert([
                'school_id' => $schoolId ?? ($user->school_id ?? Tenant::id()),
                'user_id' => $userId ?? ($user->id ?? null),
                'event' => $event,
                'severity' => $severity,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'ip' => request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function login(string $status, ?string $identifier, ?int $userId, ?int $schoolId, ?string $reason = null): void
    {
        try {
            // ورود ناموفق: اگر شناسه به یک کاربر می‌خورد، مدرسه‌اش را ثبت می‌کنیم تا در سوابق همان مدرسه دیده شود
            if ($userId === null && $schoolId === null && $identifier !== null && $identifier !== '' && in_array($status, ['failed', 'locked'], true)) {
                $id = Lockout::norm($identifier);
                $u = DB::table('users')->where('username', $id)->orWhere('mobile', $id)->orWhere('email', $id)->first(['id', 'school_id']);
                if ($u) {
                    $userId = (int) $u->id;
                    $schoolId = $u->school_id ? (int) $u->school_id : null;
                }
            }
            $ua = mb_substr((string) request()->userAgent(), 0, 250);
            DB::table('security_login_logs')->insert([
                'school_id' => $schoolId,
                'user_id' => $userId,
                'identifier' => $identifier !== null ? mb_substr(Lockout::norm($identifier), 0, 120) : null,
                'status' => $status,
                'reason' => $reason,
                'ip' => request()->ip(),
                'user_agent' => $ua,
                'device' => Device::parse($ua)['label'],
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
