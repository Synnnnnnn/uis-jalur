<?php

namespace App\Console\Commands;

use App\Actions\Academic\ImportAcademicData;
use App\Support\CsvReader;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * php artisan lnpt:import-academic sessions storage/app/private/imports/sessions.csv --dry-run
 * php artisan lnpt:import-academic courses  storage/app/private/imports/courses.csv
 *
 * See database/sql/sp3_export_sessions_courses.sql for the SP3 export queries.
 */
class ImportAcademicCommand extends Command
{
    protected $signature = 'lnpt:import-academic
        {type : sessions or courses}
        {file : Path to the CSV file}
        {--dry-run : Show what would change without saving anything}';

    protected $description = 'Import academic sessions or courses from a CSV (e.g. exported from SP3)';

    public function handle(ImportAcademicData $importer): int
    {
        $type = (string) $this->argument('type');
        $path = (string) $this->argument('file');

        if (! in_array($type, ['sessions', 'courses'], true)) {
            $this->error('Type must be "sessions" or "courses".');

            return self::FAILURE;
        }

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        try {
            $rows = CsvReader::read($path, $type === 'sessions' ? ImportAcademicData::SESSION_COLUMNS : ImportAcademicData::COURSE_COLUMNS);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $importer->{$type}($rows, $dryRun);

        $this->table(['', 'Count'], [
            ['Rows in file', count($rows)],
            ['Created', $result['created']],
            ['Updated', $result['updated']],
            ['Unchanged', $result['unchanged']],
            ['Skipped', count($result['skipped'])],
        ]);

        foreach ([...$result['skipped'], ...$result['warnings']] as $message) {
            $this->warn($message);
        }

        $this->info($dryRun ? 'Dry run: nothing was saved. Run again without --dry-run to import.' : 'Import finished.');

        return self::SUCCESS;
    }
}
