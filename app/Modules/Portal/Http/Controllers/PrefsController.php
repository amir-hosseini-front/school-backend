<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Portal\Support\PortalAccess;
use App\Modules\Portal\Support\Prefs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تنظیمات اعلان کاربر: کدام دسته از کدام کانال دریافت شود */
class PrefsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = PortalAccess::user();
        $studentId = $request->filled('student_id') ? (int) $request->query('student_id') : null;

        if ($studentId) {
            // فقط برای فرزندان خودش
            PortalAccess::requireStudent($studentId);
        }

        $values = Prefs::forUser($user, $studentId);
        $categories = [];
        foreach (Prefs::LABELS as $key => $label) {
            $categories[] = ['key' => $key, 'label' => $label] + $values[$key];
        }

        return response()->json([
            'categories' => $categories,
            'students' => \App\Modules\Portal\Support\PortalData::studentsPayload(PortalAccess::accessible()),
            'school' => $this->schoolSettings(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer'],
            'items' => ['required', 'array'],
            'items.*' => ['array'],
            'items.*.inapp' => ['sometimes', 'boolean'],
            'items.*.sms' => ['sometimes', 'boolean'],
            'items.*.email' => ['sometimes', 'boolean'],
        ]);

        $studentId = isset($data['student_id']) ? (int) $data['student_id'] : null;
        if ($studentId) {
            PortalAccess::requireStudent($studentId);
        }

        $items = [];
        foreach ($data['items'] as $category => $channels) {
            if (in_array($category, array_keys(Prefs::LABELS), true)) {
                $items[$category] = $channels;
            }
        }

        Prefs::save(PortalAccess::user(), $items, $studentId);

        return response()->json(['saved' => true, 'items' => count($items)]);
    }

    /** ساعات مجاز ارسال و قواعد کلی مدرسه (فقط خواندنی) */
    private function schoolSettings(): ?array
    {
        if (! class_exists(\App\Modules\Comms\Models\Setting::class)) {
            return null;
        }

        $s = \App\Modules\Comms\Models\Setting::where('school_id', \App\Support\Tenancy\SchoolContext::id())->first();
        if (! $s) {
            return null;
        }

        return [
            'quiet_start' => $s->quiet_start,
            'quiet_end' => $s->quiet_end,
            'urgent_bypass' => (bool) $s->urgent_bypass,
            'sms_enabled' => (bool) $s->sms_enabled,
            'email_enabled' => (bool) $s->email_enabled,
            'allow_parent_message' => (bool) $s->allow_parent_message,
            'allow_student_message' => (bool) $s->allow_student_message,
        ];
    }
}
