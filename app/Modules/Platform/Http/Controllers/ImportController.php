<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Support\Importers\CsvFile;
use App\Modules\Platform\Support\Importers\HolidayImporter;
use App\Modules\Platform\Support\Importers\Importer;
use App\Modules\Platform\Support\Importers\StaffImporter;
use App\Support\Tenancy\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ورود گروهی از CSV با پیش‌نمایش (dry_run) و گزارش خطای هر ردیف */
class ImportController extends Controller
{
    private const MAX_ROWS = 2000;

    /** @return array<string, Importer> */
    private function registry(): array
    {
        return ['staff' => new StaffImporter, 'holidays' => new HolidayImporter];
    }

    private function find(Request $request, string $type): Importer
    {
        $imp = $this->registry()[$type] ?? null;
        abort_unless($imp, 404, 'نوع ورود گروهی نامعتبر است.');
        abort_unless($request->user()->can($imp->permission()), 403, 'اجازهٔ این کار را ندارید.');

        return $imp;
    }

    public function types(Request $request): JsonResponse
    {
        $out = [];
        foreach ($this->registry() as $key => $imp) {
            if ($request->user()->can($imp->permission())) {
                $out[] = ['key' => $key, 'label' => $imp->label(), 'columns' => $imp->columns(), 'required' => $imp->required(), 'notes' => $imp->notes()];
            }
        }

        return response()->json(['data' => $out]);
    }

    public function template(Request $request, string $type)
    {
        $imp = $this->find($request, $type);

        return CsvFile::template($imp->columns(), $imp->example());
    }

    public function run(Request $request, string $type): JsonResponse
    {
        $imp = $this->find($request, $type);
        abort_unless(SchoolContext::id(), 422, 'مدرسه مشخص نشده است. (هدر X-School-Id را ارسال کنید)');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'], 'dry_run' => ['nullable', 'boolean']]);
        $dry = $request->boolean('dry_run');

        $csv = CsvFile::read($request->file('file'), self::MAX_ROWS);
        $missing = array_diff($imp->required(), $csv['header']);
        abort_if($missing, 422, 'ستون‌های لازم در فایل نیست: '.implode('، ', $missing).'. از فایل نمونه استفاده کنید.');

        $ctx = [];
        $valid = [];
        $failed = [];
        foreach ($csv['rows'] as $line => $row) {
            $ctx['line'] = $line;
            [$data, $errors] = $imp->parse($row, $ctx);
            if ($errors || $data === null) {
                $failed[] = ['line' => $line, 'errors' => $errors ?: ['ردیف نامعتبر است.']];
            } else {
                $valid[$line] = $data;
            }
        }

        if ($dry) {
            return response()->json([
                'dry_run' => true, 'total' => count($csv['rows']), 'valid' => count($valid), 'failed' => $failed,
                'sample' => array_map(fn ($d) => $imp->summary($d), array_slice(array_values($valid), 0, 8)),
            ]);
        }

        $created = 0;
        foreach ($valid as $line => $data) {
            try {
                $imp->store($data);
                $created++;
            } catch (\Throwable $e) {
                report($e);
                $failed[] = ['line' => $line, 'errors' => ['ثبت این ردیف انجام نشد.']];
            }
        }

        return response()->json(['dry_run' => false, 'total' => count($csv['rows']), 'created' => $created, 'failed' => $failed]);
    }
}
