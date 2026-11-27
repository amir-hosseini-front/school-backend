<?php

namespace App\Modules\Portal\Support;

use App\Modules\Portal\Models\Camp;
use App\Modules\Portal\Models\PortalRequest;
use App\Modules\Students\Models\Student;
use App\Support\Jalali;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * اعلان رویدادهای پنل (انتشار اردو، تصمیم درخواست) از طریق ماژول ارتباطات.
 * اگر ماژول ارتباطات نصب نباشد، بی‌صدا رد می‌شود (پنل نباید به آن وابسته شود).
 */
final class PortalNotifier
{
    public static function campPublished(Camp $camp): void
    {
        $when = Jalali::format(Carbon::parse($camp->starts_at)).' ساعت '.Carbon::parse($camp->starts_at)->format('H:i');
        $body = "اردوی «{$camp->title}» در {$when}".($camp->location ? " — محل: {$camp->location}" : '')
            .'. لطفاً وضعیت رضایت‌نامه را از پنل والدین ثبت کنید.';

        $audience = $camp->classroom_id
            ? ['type' => 'classroom', 'classroom_id' => (int) $camp->classroom_id, 'who' => ['guardians', 'students']]
            : ['type' => 'school', 'who' => ['guardians', 'students']];

        self::broadcast($camp->school_id, (int) $camp->created_by, 'general', "اردو: {$camp->title}", $body, $audience);
    }

    public static function requestDecided(PortalRequest $req, Student $student): void
    {
        $label = ['approved' => 'تأیید شد', 'rejected' => 'رد شد'][$req->status] ?? 'بررسی شد';
        $body = "درخواست شما برای {$student->full_name} {$label}."
            .($req->decision_note ? " توضیح مدرسه: {$req->decision_note}" : '');

        self::broadcast(
            $req->school_id,
            (int) (Auth::id() ?? $req->decided_by),
            'general',
            'پاسخ به درخواست: '.$req->subject,
            $body,
            ['type' => 'students', 'student_ids' => [(int) $student->id], 'who' => ['guardians']],
        );
    }

    private static function broadcast(int $schoolId, int $by, string $category, string $title, string $body, array $audience): void
    {
        if (! class_exists(\App\Modules\Comms\Models\Broadcast::class)) {
            return;
        }

        $b = new \App\Modules\Comms\Models\Broadcast();
        $b->fill([
            'kind' => 'message',
            'category' => $category,
            'title' => mb_substr($title, 0, 200),
            'body' => $body,
            'audience' => $audience,
            'channels' => ['inapp', 'sms'],
            'status' => 'draft',
        ]);
        $b->school_id = $schoolId;
        $b->created_by = $by ?: null;
        $b->save();

        \App\Modules\Comms\Support\Dispatcher::send($b);
    }
}
