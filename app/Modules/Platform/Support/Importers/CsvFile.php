<?php

namespace App\Modules\Platform\Support\Importers;

use Illuminate\Http\UploadedFile;

/** خواندن CSV (UTF-8، جداکنندهٔ «,» یا «;») با شمارهٔ ردیف‌ها */
final class CsvFile
{
    /** @return array{header: string[], rows: array<int, array<string, ?string>>} کلید ردیف‌ها = شمارهٔ خط در فایل */
    public static function read(UploadedFile $file, int $maxRows): array
    {
        $h = fopen($file->getRealPath(), 'r');
        $first = (string) fgets($h);
        rewind($h);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $header = array_map(fn ($c) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), fgetcsv($h, 0, $delim) ?: []);
        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($h, 0, $delim)) !== false) {
            $line++;
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= $maxRows) {
                fclose($h);
                abort(422, 'حداکثر '.$maxRows.' ردیف در هر بار ورود پذیرفته می‌شود.');
            }
            $row = [];
            foreach ($header as $i => $key) {
                $row[$key] = isset($cells[$i]) && trim((string) $cells[$i]) !== '' ? trim((string) $cells[$i]) : null;
            }
            $rows[$line] = $row;
        }
        fclose($h);

        return ['header' => $header, 'rows' => $rows];
    }

    public static function template(array $columns, array $example): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $example) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $columns);
            fputcsv($out, $example);
            fclose($out);
        }, 'template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
