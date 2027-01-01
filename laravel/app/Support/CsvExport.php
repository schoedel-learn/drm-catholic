<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExport
{
    /**
     * Stream a UTF-8 BOM-prefixed, formula-sanitized CSV download.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function stream(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map([self::class, 'sanitizeCell'], $headers));

            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'sanitizeCell'], $row));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection while preserving formatted phone numbers.
     */
    public static function sanitizeCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        $first = $str[0];
        if (in_array($first, ['=', '@', "\t", "\r"], true)) {
            return "'{$str}";
        }

        if (in_array($first, ['+', '-'], true) && ! preg_match('/^[\+\-]\d[\d\s\-\(\)\.]+$/', $str)) {
            return "'{$str}";
        }

        return $str;
    }
}
