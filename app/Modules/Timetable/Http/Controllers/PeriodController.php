<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Timetable\Models\Period;
use App\Modules\Timetable\Models\Slot;
use App\Modules\Timetable\Support\Resolver;
use App\Support\Digits;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** تعریف زنگ‌ها: ساعت شروع و پایان درس و زنگ تفریح */
class PeriodController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Period::orderBy('sort_order')->orderBy('start_time')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $d = $this->validated($request, null);

        $p = new Period($d);
        $p->save();

        return response()->json($p, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $p = Period::findOrFail($id);
        $p->fill($this->validated($request, $p->id))->save();

        return response()->json($p);
    }

    public function destroy(int $id): JsonResponse
    {
        $p = Period::findOrFail($id);
        if (Slot::where('period_id', $p->id)->exists()) {
            throw ValidationException::withMessages(['period' => ['این زنگ در برنامه هفتگی استفاده شده است. ابتدا درس‌های آن را از برنامه حذف کنید.']]);
        }
        $p->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?int $exceptId): array
    {
        $request->merge([
            'start_time' => Digits::toLatin((string) $request->input('start_time')),
            'end_time' => Digits::toLatin((string) $request->input('end_time')),
        ]);
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', 'in:lesson,break'],
            'start_time' => $time,
            'end_time' => $time,
        ]);

        if ($d['end_time'] <= $d['start_time']) {
            throw ValidationException::withMessages(['end_time' => ['ساعت پایان باید بعد از ساعت شروع باشد.']]);
        }

        $clash = Period::query()
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->get()->first(fn (Period $o) => Resolver::overlap($d['start_time'], $d['end_time'], $o->start_time, $o->end_time));
        if ($clash) {
            throw ValidationException::withMessages(['start_time' => ["این بازه با «{$clash->name}» ({$clash->start_time} تا {$clash->end_time}) هم‌پوشانی دارد."]]);
        }

        // ترتیب نمایش بر اساس ساعت شروع
        $d['sort_order'] = (int) str_replace(':', '', $d['start_time']);

        return $d;
    }
}
