<?php

namespace App\Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Timetable\Models\Holiday;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** تعطیلات رسمی و تعطیلی‌های اختصاصی مدرسه یا یک کلاس */
class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $d = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $d['from'] ?? now()->startOfYear()->subMonths(6)->toDateString();
        $to = $d['to'] ?? now()->addYear()->toDateString();

        return response()->json(['data' => Holiday::where('date_to', '>=', $from)->where('date_from', '<=', $to)->orderBy('date_from')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $h = new Holiday($this->validated($request->all()));
        $h->save();

        return response()->json($h, 201);
    }

    /** افزودن گروهی (مثلاً تعطیلات ثابت شمسی یک سال) ؛ موارد تکراری نادیده گرفته می‌شوند */
    public function bulk(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $request->validate(['items' => ['required', 'array', 'min:1', 'max:60']]);

        $added = 0;
        DB::transaction(function () use ($request, &$added) {
            foreach ($request->input('items') as $item) {
                $d = $this->validated($item);
                $exists = Holiday::where('date_from', $d['date_from'])->where('date_to', $d['date_to'])->where('title', $d['title'])->exists();
                if (! $exists) {
                    (new Holiday($d))->save();
                    $added++;
                }
            }
        });

        return response()->json(['added' => $added]);
    }

    public function destroy(int $id): JsonResponse
    {
        Holiday::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    private function validated(array $input): array
    {
        $school = SchoolContext::id();
        $v = validator($input, [
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'title' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::in(['official', 'school', 'class'])],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $school)],
        ]);
        if ($v->fails()) {
            throw ValidationException::withMessages($v->errors()->toArray());
        }
        $d = $v->validated();
        if ($d['kind'] === 'class' && empty($d['classroom_id'])) {
            throw ValidationException::withMessages(['classroom_id' => ['برای تعطیلی اختصاصی، کلاس را انتخاب کنید.']]);
        }
        if ($d['kind'] !== 'class') {
            $d['classroom_id'] = null;
        }

        return $d;
    }
}
