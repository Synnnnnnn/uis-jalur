<?php

namespace App\Console\Commands;

use App\Actions\Lnpt2019\Import2019;
use App\Models\Cycle;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * php artisan lnpt:import-2019 storage/app/private/imports/lnpt_2019.csv --cycle="LNPT 2026" --dry-run
 *
 * Converts 2019 LNPT activities into TERAS + JALUR records for the gap analysis.
 * Template: database/templates/lnpt_2019_template.csv. Guide: docs/lnpt-2019-import.md.
 */
class Import2019Command extends Command
{
    protected $signature = 'lnpt:import-2019
        {file : Path to the CSV file}
        {--cycle= : Cycle id or title to load into (default: the newest cycle)}
        {--dry-run : Show what would happen without saving anything}';

    protected $description = 'Convert 2019 LNPT activities into TERAS + JALUR records for the gap analysis';

    public function handle(Import2019 $importer): int
    {
        $path = (string) $this->argument('file');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $option = $this->option('cycle');
        $cycle = $option
            ? Cycle::where('id', $option)->orWhere('title', $option)->first()
            : Cycle::latest('period_start')->first();

        if ($cycle === null) {
            $this->error($option ? "Cycle not found: {$option}" : 'No cycle yet. Create one in /admin first.');

            return self::FAILURE;
        }

        try {
            $rows = $importer->readCsv($path);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $importer->import($cycle, $rows, $dryRun);

        $this->info("Cycle: {$cycle->title}");
        $this->table(['', 'Count'], [
            ['Rows in file', count($rows)],
            ['Lecturers converted', $result['lecturers']],
            ['Records created', $result['records']],
            ['Evidence notes (I-C, V-A)', $result['evidence']],
            ['2019-only items (no place in new rubric)', $result['old_only']],
            ['Lecturers skipped', count($result['skipped'])],
        ]);

        foreach ([...$result['skipped'], ...$result['warnings']] as $message) {
            $this->warn($message);
        }

        $dryRun
            ? $this->info('Dry run: nothing was saved.')
            : $this->info('Done. Open "Analisis jurang 2019" in the sidebar to see the result.');

        return self::SUCCESS;
    }
}
