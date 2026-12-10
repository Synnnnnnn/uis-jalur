<?php

namespace App\Actions\Lnpt2019;

use App\Actions\Evaluations\OpenEvaluation;
use App\Actions\Staff\ImportStaff;
use App\Enums\EvaluationStatus;
use App\Enums\Jalur;
use App\Enums\RecordSource;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\ImportMapping;
use App\Models\Record;
use App\Models\User;
use App\Support\CsvReader;
use App\Support\RecordForm;
use Database\Seeders\Lnpt2019MappingSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Converts 2019 LNPT activities (one CSV row per activity) into TERAS + JALUR records, using the
 * crosswalk in import_mappings (see Lnpt2019MappingSeeder). Purpose: show what the old form
 * already provides for the new rubric, and what it never collected.
 *
 * CSV columns: staff_no, item, title (required); mod, old_mark, teaching_target, jalur,
 * session, hours, level, role, index, category, notes (optional).
 * mod / old_mark / teaching_target / jalur may be written on any one row of a lecturer.
 *
 * Safe to run again: each run replaces that lecturer's previous 2019 import.
 * Submitted evaluations are never touched.
 */
class Import2019
{
    public const REQUIRED_COLUMNS = ['staff_no', 'item', 'title'];

    /** 2019 Mod -> jalur (agreed assumption: A teaching, B research, C administration). */
    public const MOD_JALUR = ['A' => 'J1', 'B' => 'J2', 'C' => 'J3'];

    public function __construct(private readonly OpenEvaluation $opener) {}

    /** @return array<int, array<string, string|null>> */
    public function readCsv(string $path): array
    {
        return CsvReader::read($path, self::REQUIRED_COLUMNS);
    }

    /**
     * @param  array<int, array<string, string|null>>  $rows  keyed by file line
     * @return array{lecturers: int, records: int, evidence: int, old_only: int, skipped: list<string>, warnings: list<string>}
     */
    public function import(Cycle $cycle, array $rows, bool $dryRun = false): array
    {
        $result = ['lecturers' => 0, 'records' => 0, 'evidence' => 0, 'old_only' => 0, 'skipped' => [], 'warnings' => []];
        $mappings = ImportMapping::with('component')->where('source_system', Lnpt2019MappingSeeder::SOURCE)->get()->groupBy('source_item');

        $byStaff = [];
        foreach ($rows as $line => $row) {
            $staffNo = ImportStaff::normalizeStaffNo($row['staff_no'] ?? null);

            if ($staffNo === null) {
                $result['skipped'][] = "Line {$line}: staff_no is empty.";

                continue;
            }

            $byStaff[$staffNo][$line] = $row;
        }

        DB::beginTransaction();

        try {
            foreach ($byStaff as $staffNo => $lines) {
                $this->importLecturer($cycle, (string) $staffNo, $lines, $mappings, $result);
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                AuditLog::record('lnpt2019.imported', $cycle, array_diff_key($result, ['skipped' => 1, 'warnings' => 1]));
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, string|null>>  $lines
     * @param  Collection<string, Collection<int, ImportMapping>>  $mappings
     */
    private function importLecturer(Cycle $cycle, string $staffNo, array $lines, Collection $mappings, array &$result): void
    {
        $user = User::where('staff_no', $staffNo)->first();

        if ($user === null) {
            $result['skipped'][] = "Staff {$staffNo}: not found. Import staff first (lnpt:import-staff).";

            return;
        }

        if ($user->grade === null) {
            $result['skipped'][] = "Staff {$staffNo}: no grade yet. HR sets it in /admin → Kakitangan.";

            return;
        }

        $mod = Str::upper((string) $this->first($lines, 'mod'));
        $jalur = Jalur::tryFrom(Str::upper((string) $this->first($lines, 'jalur')))
            ?? Jalur::tryFrom(self::MOD_JALUR[$mod] ?? '');

        if ($jalur === null) {
            $result['skipped'][] = "Staff {$staffNo}: give a mod (A/B/C) or a jalur (J1–J4) on at least one row.";

            return;
        }

        $evaluation = $this->opener->open($cycle, $user);

        if ($evaluation->status !== EvaluationStatus::Draft) {
            $result['skipped'][] = "Staff {$staffNo}: evaluation already submitted; not overwritten.";

            return;
        }

        $target = $this->first($lines, 'teaching_target');
        $oldMark = $this->first($lines, 'old_mark');

        $evaluation->update([
            'jalur' => $jalur,
            // Default: the lowest target in the jalur range. Override with a teaching_target column.
            'teaching_target' => is_numeric($target) ? (float) $target : $jalur->teachingTargetRange()['min'],
            'legacy_mod' => in_array($mod, ['A', 'B', 'C'], true) ? $mod : null,
            'legacy_mark' => is_numeric($oldMark) ? (float) $oldMark : null,
        ]);

        // Replace this lecturer's earlier 2019 import.
        $evaluation->records()->where('source', RecordSource::Import2019)->get()->each->delete();
        $criteriaRows = $evaluation->records()->whereNotNull('criterion_key')->with('component')->get();
        $criteriaRows->each(function (Record $record): void {
            if (isset($record->data['import_2019'])) {
                $record->update(['data' => array_diff_key($record->data, ['import_2019' => 1]) ?: null]);
            }
        });

        $unmapped = [];

        foreach ($lines as $line => $row) {
            $item = $this->itemCode($row['item'] ?? '');

            if (! isset(Lnpt2019MappingSeeder::ITEMS[$item])) {
                $result['warnings'][] = "Line {$line}: unknown item code \"{$row['item']}\". See docs/lnpt-2019-import.md.";

                continue;
            }

            $targets = ($mappings[$item] ?? collect())->filter(fn (ImportMapping $m) => self::applies($m->rule ?? [], $jalur));

            if ($targets->isEmpty()) {
                $unmapped[$item] = ($unmapped[$item] ?? 0) + 1;
                $result['old_only']++;

                continue;
            }

            foreach ($targets as $mapping) {
                $component = $mapping->component;
                $rule = $mapping->rule ?? [];

                if ($rule['evidence_only'] ?? false) {
                    // Fixed-criteria components: keep the 2019 item for the evaluator on the first criterion row.
                    $criterion = $criteriaRows->first(fn (Record $r) => (int) $r->component_id === (int) $component->id && (string) $r->criterion_key === '0');

                    if ($criterion) {
                        $data = $criterion->data ?? [];
                        $data['import_2019'][] = array_filter(['item' => $item, 'title' => $row['title'], 'notes' => $row['notes'] ?? null]);
                        $criterion->update(['data' => $data]);
                        $result['evidence']++;
                    }

                    continue;
                }

                $data = [];
                foreach ($rule['fields'] ?? [] as $column => $key) {
                    if (filled($row[$column] ?? null)) {
                        $data[$key] = $row[$column];
                    }
                }
                foreach ($rule['set'] ?? [] as $key => $value) {
                    $data[$key] ??= $value;
                }

                foreach (RecordForm::fields($component) as $field) {
                    $value = $data[$field['key']] ?? null;

                    if ($value === null) {
                        continue;
                    }

                    if ($field['kind'] === 'number') {
                        $data[$field['key']] = is_numeric($value) ? (float) $value : null;
                    } elseif ($field['kind'] === 'select' && ! in_array($value, $field['options'], true)) {
                        $result['warnings'][] = "Line {$line}: \"{$value}\" is not a valid {$field['label']} for {$component->code} (allowed: ".implode(', ', $field['options']).').';
                    }
                }

                $hasSession = collect(RecordForm::fields($component))->contains('key', 'session');

                Record::create([
                    'evaluation_id' => $evaluation->id,
                    'component_id' => $component->id,
                    'title' => $row['title'],
                    'session' => $hasSession && filled($row['session'] ?? null) ? $row['session'] : null,
                    'data' => array_filter($data, fn ($v) => $v !== null) ?: null,
                    'evidence' => filled($row['notes'] ?? null) ? $row['notes'] : 'Data LNPT 2019',
                    'source' => RecordSource::Import2019,
                    // "<2019 item>#L<line>:<component>", e.g. "A-II-2.3#L14:III-C" (the report reads the item back).
                    'source_ref' => "{$item}#L{$line}:{$component->code}",
                ]);
                $result['records']++;
            }
        }

        $evaluation->update(['legacy_unmapped' => $unmapped ?: null]);
        $result['lecturers']++;
    }

    /** Does a mapping row apply to this jalur? */
    public static function applies(array $rule, Jalur $jalur): bool
    {
        if (isset($rule['when_jalur']) && ! in_array($jalur->value, $rule['when_jalur'], true)) {
            return false;
        }

        return ! (isset($rule['unless_jalur']) && in_array($jalur->value, $rule['unless_jalur'], true));
    }

    /** "a-ii-1.1 " -> "A-II-1.1", "A-II-1.1b" -> "A-II-1.1B". */
    private function itemCode(string $value): string
    {
        return Str::upper(str_replace(' ', '', trim($value)));
    }

    /** First non-empty value of a column across a lecturer's rows. */
    private function first(array $lines, string $column): ?string
    {
        foreach ($lines as $row) {
            if (filled($row[$column] ?? null)) {
                return $row[$column];
            }
        }

        return null;
    }
}
