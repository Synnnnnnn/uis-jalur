<?php

namespace App\Actions\Academic;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Faculty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Imports academic sessions and courses from CSV files exported from SP3
 * (see database/sql/sp3_export_sessions_courses.sql). Safe to run again: rows are matched by
 * session code + programme type, and by course code, then updated in place.
 */
class ImportAcademicData
{
    public const SESSION_COLUMNS = ['session_code'];

    public const COURSE_COLUMNS = ['course_code', 'course_name'];

    /**
     * @param  array<int, array<string, ?string>>  $rows  from CsvReader, keyed by file line
     * @return array{created: int, updated: int, unchanged: int, skipped: list<string>, warnings: list<string>}
     */
    public function sessions(array $rows, bool $dryRun = false): array
    {
        return $this->run($rows, $dryRun, function (array $row, int $line, array &$result): ?Model {
            $code = trim((string) ($row['session_code'] ?? ''));

            if ($code === '') {
                $result['skipped'][] = "Line {$line}: no session_code.";

                return null;
            }

            $session = AcademicSession::firstOrNew([
                'code' => $code,
                'programme_type' => trim((string) ($row['programme_type'] ?? '')),
            ]);

            $session->fill([
                'academic_year' => $this->text($row['academic_year'] ?? null),
                'term' => is_numeric($row['term'] ?? null) ? (int) $row['term'] : null,
                'start_date' => $this->date($row['start_date'] ?? null, $line, 'start_date', $result),
                'end_date' => $this->date($row['end_date'] ?? null, $line, 'end_date', $result),
            ]);

            return $session;
        });
    }

    /**
     * @param  array<int, array<string, ?string>>  $rows
     * @return array{created: int, updated: int, unchanged: int, skipped: list<string>, warnings: list<string>}
     */
    public function courses(array $rows, bool $dryRun = false): array
    {
        $faculties = Faculty::pluck('id', 'code');

        return $this->run($rows, $dryRun, function (array $row, int $line, array &$result) use ($faculties): ?Model {
            $code = strtoupper(trim((string) ($row['course_code'] ?? '')));
            $name = $this->text($row['course_name'] ?? null);

            if ($code === '' || $name === null) {
                $result['skipped'][] = "Line {$line}: course_code and course_name are required.";

                return null;
            }

            $facultyCode = $this->text($row['faculty_code'] ?? null);
            $facultyId = $facultyCode === null ? null : ($faculties[$facultyCode] ?? null);

            if ($facultyCode !== null && $facultyId === null) {
                $result['warnings'][] = "Line {$line}: faculty \"{$facultyCode}\" not found; {$code} saved without a faculty.";
            }

            $course = Course::firstOrNew(['code' => $code]);
            $course->fill([
                'name' => $name,
                'credit_hours' => is_numeric($row['credit_hours'] ?? null) ? (int) $row['credit_hours'] : null,
                'faculty_id' => $facultyId,
            ]);

            return $course;
        });
    }

    /**
     * Shared loop: build or update one model per row, count what changed, roll back on a dry run.
     */
    private function run(array $rows, bool $dryRun, callable $build): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => [], 'warnings' => []];

        DB::beginTransaction();

        try {
            foreach ($rows as $line => $row) {
                $model = $build($row, $line, $result);

                if ($model === null) {
                    continue;
                }

                match (true) {
                    ! $model->exists => $result['created']++,
                    $model->isDirty() => $result['updated']++,
                    default => $result['unchanged']++,
                };

                $model->save();
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** Accepts 2026-06-20 (SP3 export) or 20/06/2026 (after opening the CSV in Excel). */
    private function date(?string $value, int $line, string $column, array &$result): ?string
    {
        $value = $this->text($value);

        if ($value === null) {
            return null;
        }

        foreach (['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $value);

                if ($date !== null && $date->format($format) === $value) {
                    return $date->toDateString();
                }
            } catch (Throwable) {
                // try the next format
            }
        }

        $result['warnings'][] = "Line {$line}: {$column} \"{$value}\" is not a date; left empty.";

        return null;
    }
}
