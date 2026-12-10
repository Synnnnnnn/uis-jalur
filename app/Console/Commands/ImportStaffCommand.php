<?php

namespace App\Console\Commands;

use App\Actions\Staff\ImportStaff;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * php artisan lnpt:import-staff storage/app/private/imports/fmkk_staff.csv --dry-run
 *
 * One-off import of staff from a CSV (see database/sql/sp3_export_staff.sql for the SP3 export).
 */
class ImportStaffCommand extends Command
{
    protected $signature = 'lnpt:import-staff
        {file : Path to the CSV file}
        {--dry-run : Show what would change without saving anything}';

    protected $description = 'Import lecturers, departments and faculties from a CSV (e.g. exported from SP3)';

    public function handle(ImportStaff $importer): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        try {
            $rows = $importer->readCsv($path);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $importer->import($rows, $dryRun);

        $this->table(['', 'Count'], [
            ['Rows in file', count($rows)],
            ['Staff created', $result['created']],
            ['Staff updated', $result['updated']],
            ['Staff unchanged', $result['unchanged']],
            ['New faculties', $result['faculties']],
            ['New departments', $result['departments']],
            ['Rows skipped', count($result['skipped'])],
        ]);

        foreach ($result['skipped'] as $reason) {
            $this->warn($reason);
        }

        $dryRun
            ? $this->info('Dry run: nothing was saved. Run again without --dry-run to import.')
            : $this->info('Import finished. Grades and PP1/PP2 are set by HR in /admin.');

        return self::SUCCESS;
    }
}
