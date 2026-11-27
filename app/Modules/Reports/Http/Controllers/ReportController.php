<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Reports\Support\Exporter;
use App\Modules\Reports\Support\ReportEngine;
use App\Modules\Reports\Support\XlsxWriter;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** فهرست گزارش‌ها، اجرا و خروجی CSV/Excel */
class ReportController extends Controller
{
    private const FILTER_KEYS = ['from', 'to', 'grade_id', 'classroom_id', 'subject_id', 'staff_id', 'min_absences', 'level', 'window_days', 'jalali_year', 'jalali_month'];

    public function catalog(Request $request): JsonResponse
    {
        $user = $request->user();
        $sid = SchoolContext::id();
        abort_unless($sid, 422, 'مدرسه مشخص نشده است.');

        $reports = collect(ReportEngine::catalog())->filter(fn ($d) => $user->can($d['permission']))->values();

        return response()->json([
            'reports' => $reports,
            'lookups' => [
                'grades' => DB::table('grades')->where('school_id', $sid)->orderBy('sort_order')->get(['id', 'name']),
                'classrooms' => DB::table('classrooms')->where('school_id', $sid)->where('is_active', true)->where('type', 'main')->orderBy('grade_id')->orderBy('name')->get(['id', 'name', 'grade_id']),
                'subjects' => DB::table('subjects')->where('school_id', $sid)->orderBy('name')->get(['id', 'name']),
                'teachers' => DB::table('staff')->where('school_id', $sid)->where('status', 'active')->where('staff_type', 'teacher')->orderBy('last_name')->get(['id', 'first_name', 'last_name'])
                    ->map(fn ($s) => ['id' => $s->id, 'full_name' => trim($s->first_name.' '.$s->last_name)])->values(),
                'users' => $user->can('reports.manage')
                    ? User::where('school_id', $sid)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                    : [],
            ],
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        [$key, $filters] = $this->resolve($request);

        return response()->json(ReportEngine::run($key, $filters) + ['key' => $key]);
    }

    public function export(Request $request): Response
    {
        [$key, $filters] = $this->resolve($request);
        $format = $request->query('format', 'csv');
        abort_unless(in_array($format, ['csv', 'xlsx'], true), 422, 'قالب خروجی نامعتبر است.');

        $result = ReportEngine::run($key, $filters);

        if ($format === 'xlsx') {
            abort_unless(XlsxWriter::available(), 422, 'خروجی Excel نیازمند افزونهٔ zip در PHP است؛ از CSV استفاده کنید.');
            $path = Exporter::xlsx($result);

            return response()->download($path, Exporter::filename($result['title'], 'xlsx'), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        return response(Exporter::csv($result), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.Exporter::filename($result['title'], 'csv').'"',
        ]);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function resolve(Request $request): array
    {
        $key = (string) $request->query('key', $request->input('key', ''));
        $def = ReportEngine::def($key);
        abort_unless($def, 404, 'گزارش نامعتبر است.');
        abort_unless($request->user()->can($def['permission']), 403, 'دسترسی به این گزارش ندارید.');

        $src = $request->isMethod('get') ? $request->query() : $request->all();
        $raw = is_array($src['filters'] ?? null) ? $src['filters'] : $src;
        $filters = array_filter(array_intersect_key($raw, array_flip(self::FILTER_KEYS)), fn ($v) => $v !== null && $v !== '');

        validator($filters, [
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'grade_id' => ['nullable', 'integer'], 'classroom_id' => ['nullable', 'integer'], 'subject_id' => ['nullable', 'integer'], 'staff_id' => ['nullable', 'integer'],
            'min_absences' => ['nullable', 'integer', 'min:1', 'max:200'], 'level' => ['nullable', 'in:high,medium'], 'window_days' => ['nullable', 'integer', 'min:7', 'max:180'],
            'jalali_year' => ['nullable', 'integer', 'min:1300', 'max:1600'], 'jalali_month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ])->validate();

        return [$key, $filters];
    }
}
