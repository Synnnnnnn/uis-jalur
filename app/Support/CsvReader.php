<?php

namespace App\Support;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads a CSV with a header row into rows keyed by snake_case column name, numbered by file line.
 * Handles the UTF-8 BOM that Excel and database tools often add, stray spaces in headers,
 * and blank lines.
 */
final class CsvReader
{
    /**
     * @param  list<string>  $required  columns that must be present
     * @return array<int, array<string, string|null>>
     */
    public static function read(string $path, array $required = []): array
    {
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Cannot open {$path}.");
        }

        $header = fgetcsv($handle, escape: '');

        if (! $header) {
            fclose($handle);

            throw new RuntimeException('The file is empty.');
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $header = array_map(fn ($h) => Str::snake(Str::lower(trim((string) $h))), $header);

        $missing = array_diff($required, $header);

        if ($missing !== []) {
            fclose($handle);

            throw new RuntimeException('Missing column(s): '.implode(', ', $missing).'.');
        }

        $rows = [];
        $line = 1;

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $line++;

            if ($values === [null] || $values === [] || implode('', array_map('trim', array_map('strval', $values))) === '') {
                continue;
            }

            $values = array_pad(array_slice($values, 0, count($header)), count($header), null);
            $rows[$line] = array_combine($header, array_map(fn ($v) => $v === null ? null : trim((string) $v), $values));
        }

        fclose($handle);

        return $rows;
    }
}
