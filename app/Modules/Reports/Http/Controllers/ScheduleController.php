<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Reports\Models\ReportRun;
use App\Modules\Reports\Models\ReportSchedule;
use App\Modules\Reports\Support\ReportEngine;
use App\Modules\Reports\Support\ScheduleRunner;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** گزارش‌های زمان‌بندی‌شده و فهرست گزارش‌های ارسال‌شده */
class ScheduleController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = ReportSchedule::orderByDesc('id')->get();
        $users = User::where('school_id', SchoolContext::id())->pluck('name', 'id');

        return response()->json(['data' => $rows->map(fn (ReportSchedule $s) => $s->toArray() + [
            'report_title' => ReportEngine::def($s->report_key)['title'] ?? $s->report_key,
            'recipients' => collect($s->recipient_user_ids ?? [])->map(fn ($id) => $users[$id] ?? '—')->values(),
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است.');
        $s = new ReportSchedule($this->validated($request));
        $s->school_id = SchoolContext::id();
        $s->created_by = auth()->id();
        $s->save();

        return response()->json($s, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $s = ReportSchedule::findOrFail($id);
        $s->update($this->validated($request));

        return response()->json($s->fresh());
    }

    public function destroy(int $id): JsonResponse
    {
        ReportSchedule::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    /** اجرای فوری و ارسال به گیرندگان */
    public function runNow(int $id): JsonResponse
    {
        $s = ReportSchedule::findOrFail($id);
        $run = ScheduleRunner::execute($s);
        abort_if(! $run, 422, 'اجرای گزارش ناموفق بود: '.($s->fresh()->last_error ?? 'خطای نامشخص'));

        return response()->json($this->runRow($run));
    }

    /** فهرست گزارش‌های تولیدشده: مدیر همه، دیگران فقط ارسال‌شده به خودشان */
    public function runs(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = ReportRun::orderByDesc('id')->limit(100);
        $rows = $q->get();
        if (! $user->can('reports.manage')) {
            $rows = $rows->filter(fn (ReportRun $r) => in_array($user->id, array_map('intval', $r->recipient_user_ids ?? []), true))->values();
        }

        return response()->json(['data' => $rows->map(fn (ReportRun $r) => $this->runRow($r))->values()]);
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $run = ReportRun::findOrFail($id);
        $user = $request->user();
        abort_unless($user->can('reports.manage') || in_array($user->id, array_map('intval', $run->recipient_user_ids ?? []), true), 403, 'دسترسی ندارید.');
        abort_unless($run->path && Storage::disk('local')->exists($run->path), 404, 'فایل پیدا نشد.');

        return Storage::disk('local')->download($run->path, basename($run->path));
    }

    private function runRow(ReportRun $r): array
    {
        return ['id' => $r->id, 'title' => $r->title, 'report_key' => $r->report_key, 'row_count' => $r->row_count, 'summary' => $r->summary,
            'generated_at' => $r->generated_at?->toIso8601String(), 'schedule_id' => $r->schedule_id];
    }

    private function validated(Request $request): array
    {
        $sid = SchoolContext::id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'report_key' => ['required', 'string', 'max:40'],
            'filters' => ['nullable', 'array'],
            'frequency' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'weekday' => ['nullable', 'integer', 'min:1', 'max:7'],
            'month_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'send_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'recipient_user_ids' => ['required', 'array', 'min:1', 'max:30'],
            'recipient_user_ids.*' => ['integer', Rule::exists('users', 'id')->where('school_id', $sid)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $def = ReportEngine::def($data['report_key']);
        abort_unless($def, 422, 'گزارش نامعتبر است.');
        abort_unless($request->user()->can($def['permission']), 403, 'دسترسی به این گزارش را ندارید.');
        abort_if($data['frequency'] === 'weekly' && empty($data['weekday']), 422, 'روز هفته را مشخص کنید.');
        abort_if($data['frequency'] === 'monthly' && empty($data['month_day']), 422, 'روز ماه را مشخص کنید.');

        $allowed = array_merge($def['filters'], ['period_days']);
        $data['filters'] = array_filter(array_intersect_key($data['filters'] ?? [], array_flip($allowed)), fn ($v) => $v !== null && $v !== '');
        $data['recipient_user_ids'] = array_values(array_unique(array_map('intval', $data['recipient_user_ids'])));

        return $data;
    }
}
