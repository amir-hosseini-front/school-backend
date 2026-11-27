<?php

namespace App\Modules\Workflow\Support;

use App\Support\Tenancy\SchoolContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** تاریخچهٔ فقط‌افزودنی (هیچ مسیری برای ویرایش یا حذف آن وجود ندارد) */
final class History
{
    public static function log(string $action, string $subjectType, int $subjectId, ?string $summary = null, ?int $schoolId = null): void
    {
        try {
            DB::table('wf_history')->insert([
                'school_id' => $schoolId ?? SchoolContext::id() ?? Auth::user()?->school_id, 'user_id' => Auth::id(), 'action' => $action,
                'subject_type' => $subjectType, 'subject_id' => $subjectId, 'summary' => $summary ? mb_substr($summary, 0, 300) : null, 'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
