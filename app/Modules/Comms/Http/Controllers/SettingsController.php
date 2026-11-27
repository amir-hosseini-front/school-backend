<?php

namespace App\Modules\Comms\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Comms\Models\Setting;
use App\Modules\Comms\Models\Template;
use App\Modules\Comms\Support\Renderer;
use App\Modules\Comms\Support\Settings;
use App\Modules\Comms\Http\Controllers\BroadcastController as B;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** تنظیمات ارتباطات (ساعات مجاز ارسال و محدودیت‌ها) و قالب‌های پیام */
class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');

        return response()->json(Settings::for((int) SchoolContext::id()));
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $request->merge(['quiet_start' => Digits::toLatin((string) $request->input('quiet_start')), 'quiet_end' => Digits::toLatin((string) $request->input('quiet_end'))]);
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $d = $request->validate([
            'quiet_start' => $time, 'quiet_end' => $time,
            'urgent_bypass' => ['boolean'], 'allow_parent_message' => ['boolean'], 'allow_student_message' => ['boolean'],
            'sms_enabled' => ['boolean'], 'email_enabled' => ['boolean'],
        ]);

        $s = Settings::for((int) SchoolContext::id());
        $s->fill($d)->save();

        return response()->json($s);
    }

    // ---------- قالب‌ها ----------
    public function templates(): JsonResponse
    {
        return response()->json(['data' => Template::orderBy('name')->get(), 'placeholders' => Renderer::PLACEHOLDERS]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $t = new Template($this->templateData($request));
        $t->save();

        return response()->json($t, 201);
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $t = Template::findOrFail($id);
        $t->fill($this->templateData($request))->save();

        return response()->json($t);
    }

    public function destroyTemplate(int $id): JsonResponse
    {
        Template::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    private function templateData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(B::CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
    }
}
