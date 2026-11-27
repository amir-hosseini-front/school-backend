<?php

namespace App\Modules\Behavior\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Behavior\Models\GuardianContact;
use App\Modules\Behavior\Support\BehaviorAccess;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ارتباط کنترل‌شده با والدین: ثبت تماس و اطلاع‌رسانی از طریق ماژول ارتباطات */
class ContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = GuardianContact::with(['student:id,first_name,last_name,student_code']);

        if ($request->filled('student_id')) {
            $query->where('student_id', $request->query('student_id'));
        }

        return response()->json(['data' => $query->orderByDesc('contacted_at')->limit(200)->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');

        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'channel' => ['required', Rule::in(['phone', 'message', 'meeting'])],
            'summary' => ['required', 'string', 'max:2000'],
            'contacted_at' => ['nullable', 'date'],
            'notify_guardian' => ['nullable', 'boolean'],
        ]);

        $student = Student::findOrFail($data['student_id']);
        $notify = (bool) ($data['notify_guardian'] ?? false);

        $contact = new GuardianContact([
            'student_id' => $student->id,
            'channel' => $data['channel'],
            'summary' => $data['summary'],
            'contacted_at' => $data['contacted_at'] ?? now(),
            'guardian_notified' => false,
        ]);
        $contact->staff_id = BehaviorAccess::staffId();
        $contact->created_by = auth()->id();
        $contact->save();

        if ($notify) {
            $sent = $this->notifyGuardians($student, $data['summary']);
            if ($sent) {
                $contact->update(['guardian_notified' => true]);
            }
        }

        return response()->json($contact->fresh()->load('student:id,first_name,last_name'), 201);
    }

    public function destroy(int $id): JsonResponse
    {
        GuardianContact::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** پیام درون‌برنامه‌ای/پیامکی به ولی‌ها از طریق ماژول ارتباطات (اگر نصب باشد) */
    private function notifyGuardians(Student $student, string $summary): bool
    {
        if (! class_exists(\App\Modules\Comms\Models\Broadcast::class)) {
            return false;
        }

        $b = new \App\Modules\Comms\Models\Broadcast();
        $b->fill([
            'kind' => 'message',
            'category' => 'general',
            'title' => 'پیام مدرسه درباره '.$student->full_name,
            'body' => $summary,
            'audience' => ['type' => 'students', 'student_ids' => [(int) $student->id], 'who' => ['guardians']],
            'channels' => ['inapp', 'sms'],
            'status' => 'draft',
        ]);
        $b->school_id = $student->school_id;
        $b->created_by = auth()->id();
        $b->save();

        \App\Modules\Comms\Support\Dispatcher::send($b);

        return true;
    }
}
