<?php

namespace App\Modules\Grades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Modules\Grades\Models\GradingScheme;
use App\Modules\Grades\Support\ReportCardBuilder;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** معیار ارزشیابی هر مقطع (عددی، توصیفی، کیفی) + قالب کارنامه */
class SchemeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => GradingScheme::with(['levels', 'stage:id,name'])->orderBy('id')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        [$data, $levels] = $this->validated($request, null);

        $scheme = DB::transaction(function () use ($data, $levels) {
            $scheme = GradingScheme::create($data);
            $this->syncLevels($scheme, $levels);

            return $scheme;
        });

        return response()->json($scheme->load(['levels', 'stage:id,name']), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $scheme = GradingScheme::findOrFail($id);
        [$data, $levels] = $this->validated($request, $scheme);

        DB::transaction(function () use ($scheme, $data, $levels) {
            $scheme->update($data);
            $this->syncLevels($scheme, $levels);
        });

        return response()->json($scheme->load(['levels', 'stage:id,name']));
    }

    public function destroy(int $id): JsonResponse
    {
        GradingScheme::findOrFail($id)->delete();

        return response()->json(null, 204);
    }

    // ---------- قالب کارنامه ----------

    public function template(): JsonResponse
    {
        return response()->json(ReportCardBuilder::template());
    }

    public function saveTemplate(Request $request): JsonResponse
    {
        $school = School::findOrFail(SchoolContext::id() ?? abort(422, 'مدرسه مشخص نشده است.'));

        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'header' => ['nullable', 'string', 'max:300'],
            'footer' => ['nullable', 'string', 'max:500'],
            'principal' => ['nullable', 'string', 'max:100'],
            'show_rank' => ['boolean'],
            'show_class_average' => ['boolean'],
        ]);

        $settings = $school->settings ?? [];
        $settings['report_card'] = $data;
        $school->update(['settings' => $settings]);

        return response()->json(ReportCardBuilder::template());
    }

    // ---------- ابزارها ----------

    private function validated(Request $request, ?GradingScheme $current): array
    {
        $school = SchoolContext::id();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'stage_id' => [
                'nullable',
                Rule::exists('stages', 'id')->where('school_id', $school),
                Rule::unique('grading_schemes', 'stage_id')->where('school_id', $school)->ignore($current?->id),
            ],
            'type' => ['required', Rule::in(GradingScheme::TYPES)],
            'min_score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'max_score' => ['required', 'numeric', 'gt:min_score', 'max:1000'],
            'pass_mark' => ['required', 'numeric', 'gte:min_score', 'lte:max_score'],
            'decimals' => ['required', 'integer', 'min:0', 'max:3'],
            'levels' => ['nullable', 'array', 'max:12'],
            'levels.*.label' => ['required', 'string', 'max:60'],
            'levels.*.value' => ['required', 'numeric', 'gte:min_score', 'lte:max_score'],
        ]);

        $levels = $data['levels'] ?? [];
        unset($data['levels']);

        if ($data['type'] !== 'numeric' && count($levels) < 2) {
            throw ValidationException::withMessages(['levels' => ['برای معیار توصیفی یا کیفی حداقل دو سطح لازم است.']]);
        }
        if ($data['type'] === 'numeric') {
            $levels = [];
        }

        return [$data, $levels];
    }

    private function syncLevels(GradingScheme $scheme, array $levels): void
    {
        $scheme->levels()->delete();
        foreach (array_values($levels) as $i => $level) {
            $scheme->levels()->create(['label' => $level['label'], 'value' => $level['value'], 'sort_order' => $i]);
        }
    }
}
