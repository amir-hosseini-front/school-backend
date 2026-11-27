<?php

namespace App\Modules\Reports\Support;

use Illuminate\Support\Str;

/** خروجی گزارش‌ها: CSV (سازگار با Excel) و XLSX */
final class Exporter
{
    public static function filename(string $title, string $ext): string
    {
        $slug = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', $title) ?? 'report', '-') ?: 'report';

        return Str::limit($slug, 60, '').'-'.now()->format('Ymd-His').'.'.$ext;
    }

    /** @param array<string, mixed> $result */
    public static function csv(array $result): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF"); // BOM برای نمایش درست فارسی در Excel
        fputcsv($h, array_column($result['columns'], 'label'));
        foreach ($result['rows'] as $row) {
            fputcsv($h, self::values($result, $row));
        }
        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return (string) $out;
    }

    /** @return string مسیر فایل موقت xlsx @param array<string, mixed> $result */
    public static function xlsx(array $result): string
    {
        $rows = array_map(fn ($row) => self::values($result, $row), $result['rows']);

        return XlsxWriter::build($result['title'], array_column($result['columns'], 'label'), $rows);
    }

    /** @param array<string, mixed> $result @param array<string, mixed> $row @return array<int, mixed> */
    private static function values(array $result, array $row): array
    {
        $out = [];
        foreach ($result['columns'] as $c) {
            $v = $row[$c['key']] ?? null;
            if (is_string($v) && in_array($c['type'], ['number', 'percent', 'money'], true) && is_numeric($v)) {
                $v = $v + 0;
            }
            $out[] = $v;
        }

        return $out;
    }
}
