<?php

namespace App\Reports;

use App\Actions\Lnpt2019\Import2019;
use App\Enums\Jalur;
use App\Enums\ScoringMethod;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\ImportMapping;
use App\Scoring\ComponentInput;
use App\Scoring\EvaluationScorer;
use App\Scoring\RowDecision;
use App\Scoring\ScoringEngine;
use App\Scoring\ScoringInput;
use App\Scoring\ScoringRow;
use Database\Seeders\Lnpt2019MappingSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the 2019 data gives the new rubric, component by component.
 *
 * Every record is treated as accepted: 2019 activities were already verified by PPP/PPK under
 * the old system. Each TERAS/JALUR component then falls into one bucket:
 *
 *  - auto:      the new formula scores it from 2019 data alone (I-A hours, II-A UBP, III-A/B/C...).
 *               A mapped component where the lecturer had no 2019 activity scores 0 here.
 *  - evaluator: 2019 evidence exists, but the new rubric needs an evaluator's 1–5 judgement
 *               (V-B, J3-A, fixed criteria I-C and V-A...). No score is invented.
 *  - gap:       the 2019 form never collected this (I-B, CPD, most JALUR components).
 *
 * Bonus is left out. The three buckets always add up to 100 marks.
 */
final class GapReport
{
    public const AUTO = 'auto';

    public const EVALUATOR = 'evaluator';

    public const GAP = 'gap';

    /** @var array<string, list<string>> jalur => component codes a 2019 item maps to */
    private array $coveredCache = [];

    public function __construct(
        private readonly EvaluationScorer $scorer,
        private readonly ScoringEngine $engine,
    ) {}

    /**
     * @return array{
     *     components: list<array{code: string, title: string, group: string, max: float, bucket: string, mark: float|null, note: string, sources: list<string>}>,
     *     totals: array{auto_mark: float, auto_max: float, evaluator_max: float, gap_max: float}
     * }
     */
    public function forEvaluation(Evaluation $evaluation): array
    {
        $input = $this->scorer->input($evaluation);
        $components = Component::query()->applicableTo($evaluation)->get()->keyBy('code');
        $covered = $this->covered($evaluation->jalur);
        $sources = $this->sourcesByComponent($evaluation);

        // Every row accepted, no evaluator scores: only formula components can earn marks.
        $accepted = array_map(fn (ComponentInput $c) => new ComponentInput(
            code: $c->code,
            group: $c->group,
            method: $c->method,
            weight: $c->weight,
            minimum: $c->minimum,
            hasCriteria: $c->hasCriteria,
            rows: array_map(fn (ScoringRow $r) => new ScoringRow($r->id, $r->title, $r->fields, new RowDecision('valid')), $c->rows),
            emptyConfirmed: true,
            overallScore: null,
        ), $input->components);

        $scored = $this->engine->score(new ScoringInput($input->grade, $input->teachingTarget, $accepted, $input->settings));

        $rows = [];
        $totals = ['auto_mark' => 0.0, 'auto_max' => 0.0, 'evaluator_max' => 0.0, 'gap_max' => 0.0];

        foreach ($accepted as $component) {
            if ($component->isBonus()) {
                continue;
            }

            $model = $components[$component->code];
            $source = $model->shares_records_of ?? $component->code;
            $isCovered = in_array($source, $covered, true);
            $hasData = $component->hasCriteria
                ? collect($component->rows)->contains(fn (ScoringRow $r) => ! empty($r->fields['import_2019']))
                : $component->rows !== [];
            $isFormula = ! $component->hasCriteria
                && ! in_array($component->method, [ScoringMethod::Average, ScoringMethod::Impact], true);

            [$bucket, $mark, $note] = match (true) {
                ! $isCovered && ! $hasData => [self::GAP, null, $this->gapNote($component->code, $evaluation->jalur)],
                $isFormula => [self::AUTO, $scored->items[$component->code]->mark, $hasData ? $scored->items[$component->code]->detail : 'Tiada aktiviti dalam data 2019'],
                $component->hasCriteria || $hasData => [self::EVALUATOR, null, $hasData ? 'Bukti 2019 ada; perlu skor penilai 1–5' : 'Dinilai ikut kriteria; perlu skor penilai 1–5'],
                default => [self::AUTO, 0.0, 'Tiada aktiviti dalam data 2019'],
            };

            $totals[$bucket.'_max'] += $component->weight;
            if ($bucket === self::AUTO) {
                $totals['auto_mark'] += $mark;
            }

            $rows[] = [
                'code' => $component->code,
                'title' => $model->title,
                'group' => $component->group,
                'max' => $component->weight,
                'bucket' => $bucket,
                'mark' => $mark,
                'note' => $note,
                'sources' => $sources[$source] ?? [],
            ];
        }

        return ['components' => $rows, 'totals' => $totals];
    }

    /**
     * Every converted lecturer in a cycle, plus how often each component lands in each bucket.
     *
     * @return array{lecturers: list<array{evaluation: Evaluation, totals: array}>, components: array<string, array{title: string, auto: int, evaluator: int, gap: int}>}
     */
    public function forCycle(Cycle $cycle): array
    {
        $evaluations = $this->convertedEvaluations($cycle);
        $lecturers = [];
        $components = [];

        foreach ($evaluations as $evaluation) {
            $report = $this->forEvaluation($evaluation);
            $lecturers[] = ['evaluation' => $evaluation, 'totals' => $report['totals']];

            foreach ($report['components'] as $row) {
                $components[$row['code']] ??= ['title' => $row['title'], self::AUTO => 0, self::EVALUATOR => 0, self::GAP => 0];
                $components[$row['code']][$row['bucket']]++;
            }
        }

        uksort($components, fn ($a, $b) => $this->sortKey($a) <=> $this->sortKey($b));

        return ['lecturers' => $lecturers, 'components' => $components];
    }

    /** @return Collection<int, Evaluation> evaluations in the cycle that hold 2019 data */
    public function convertedEvaluations(Cycle $cycle): Collection
    {
        return Evaluation::query()
            ->where('cycle_id', $cycle->id)
            ->whereNotNull('grade')
            ->whereNotNull('jalur')
            ->where(fn ($q) => $q->whereNotNull('legacy_mod')
                ->orWhereNotNull('legacy_mark')
                ->orWhereHas('records', fn ($r) => $r->where('source', 'import_2019')))
            ->with(['pyd', 'cycle', 'records.reviews', 'componentReviews'])
            ->get()
            ->sortBy(fn (Evaluation $e) => $e->pyd->name)
            ->values();
    }

    /** Component codes that at least one 2019 item maps to, for this jalur. @return list<string> */
    private function covered(?Jalur $jalur): array
    {
        if ($jalur === null) {
            return [];
        }

        return $this->coveredCache[$jalur->value] ??= ImportMapping::with('component')
            ->where('source_system', Lnpt2019MappingSeeder::SOURCE)
            ->get()
            ->filter(fn (ImportMapping $m) => Import2019::applies($m->rule ?? [], $jalur))
            ->map(fn (ImportMapping $m) => $m->component->code)
            ->unique()
            ->values()
            ->all();
    }

    /** Which 2019 items fed each component for this lecturer, e.g. ["Penerbitan ×2"]. */
    private function sourcesByComponent(Evaluation $evaluation): array
    {
        $byComponent = [];

        foreach ($evaluation->records as $record) {
            if ($record->criterion_key !== null) {
                foreach ($record->data['import_2019'] ?? [] as $entry) {
                    $byComponent[$record->component_id][$entry['item']] = ($byComponent[$record->component_id][$entry['item']] ?? 0) + 1;
                }

                continue;
            }

            if ($record->source?->value === 'import_2019' && str_contains((string) $record->source_ref, '#')) {
                $item = Str::before($record->source_ref, '#');
                $byComponent[$record->component_id][$item] = ($byComponent[$record->component_id][$item] ?? 0) + 1;
            }
        }

        $codes = Component::whereIn('id', array_keys($byComponent))->pluck('code', 'id');
        $result = [];

        foreach ($byComponent as $componentId => $items) {
            foreach ($items as $item => $count) {
                $result[$codes[$componentId]][] = (Lnpt2019MappingSeeder::ITEMS[$item] ?? $item)." ×{$count}";
            }
        }

        return $result;
    }

    private function gapNote(string $code, ?Jalur $jalur): string
    {
        return match (true) {
            $code === 'I-B' => 'Borang 2019 tidak mengumpul penilaian pelajar dan pencerapan (boleh diisi dari SP3)',
            in_array($code, ['IV-A', 'IV-B'], true) => 'Borang 2019 tidak merekod jam latihan (CPD)',
            str_starts_with($code, 'J2') && $jalur === Jalur::J2 => 'Tiada item 2019 khusus; geran dan penerbitan 2019 sudah dikira dalam TERAS III dan tidak boleh dikira dua kali',
            default => 'Borang 2019 tidak mengumpul data ini',
        };
    }

    /** Sort I..V before J1..J4, then by code. */
    private function sortKey(string $code): string
    {
        return (str_starts_with($code, 'J') ? '2' : '1').$code;
    }
}
