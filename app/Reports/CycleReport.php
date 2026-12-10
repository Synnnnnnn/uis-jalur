<?php

namespace App\Reports;

use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\Evaluation;
use App\Models\Faculty;
use App\Scoring\EvaluationScorer;
use Illuminate\Support\Collection;

/**
 * The HR report for one cycle: one row per LNPT and summary figures.
 *
 * Marks: a published LNPT uses its frozen result (evaluation_results); an LNPT both evaluators
 * have finished but HR has not yet published uses the live combined mark, labelled as
 * provisional; anything earlier has no mark. Bonus counts only once published (HR approves it).
 * Summary figures (average, bands, by jalur and department) use published marks only.
 */
final class CycleReport
{
    public const TERAS_GROUPS = ['I', 'II', 'III', 'IV', 'V'];

    /** Final-mark bands for the distribution, highest first: [label, lower bound]. */
    public const BANDS = [['90 ke atas', 90], ['80 – 89.99', 80], ['70 – 79.99', 70], ['60 – 69.99', 60], ['Bawah 60', null]];

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $filters  human-readable filters used, label => value
     */
    private function __construct(
        public readonly Cycle $cycle,
        public readonly Collection $rows,
        public readonly array $filters,
    ) {}

    /**
     * @param  array{faculty_id?: ?int, department_id?: ?int, grade?: ?string, jalur?: ?string, status?: ?string}  $filters
     */
    public static function build(Cycle $cycle, array $filters = []): self
    {
        $scorer = app(EvaluationScorer::class);

        $evaluations = Evaluation::query()
            ->whereBelongsTo($cycle)
            ->with(['pyd.faculty', 'pyd.department', 'pp1', 'pp2', 'result', 'cycle'])
            ->when($filters['faculty_id'] ?? null, fn ($q, $id) => $q->whereHas('pyd', fn ($p) => $p->where('faculty_id', $id)))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->whereHas('pyd', fn ($p) => $p->where('department_id', $id)))
            ->when($filters['grade'] ?? null, fn ($q, $grade) => $q->where('grade', $grade))
            ->when($filters['jalur'] ?? null, fn ($q, $jalur) => $q->where('jalur', $jalur))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->get()
            ->sortBy(fn (Evaluation $e) => [$e->pyd->faculty?->name ?? '', $e->pyd->department?->name ?? '', $e->pyd->name])
            ->values();

        $rows = $evaluations->map(fn (Evaluation $e) => self::row($e, $scorer));

        return new self($cycle, $rows, self::describeFilters($filters));
    }

    /** @return array<string, mixed> */
    private static function row(Evaluation $e, EvaluationScorer $scorer): array
    {
        $marks = ['source' => null, 'teras' => null, 'jalur' => null, 'bonus' => null, 'total' => null, 'groups' => []];

        if ($e->status === EvaluationStatus::Published && $e->result) {
            $items = $e->result->breakdown['final']['items'] ?? [];
            $marks = [
                'source' => 'Diterbitkan',
                'teras' => (float) $e->result->teras,
                'jalur' => (float) $e->result->jalur,
                'bonus' => (float) $e->result->bonus,
                'total' => (float) $e->result->total,
                'groups' => self::groupSums(collect($items)->map(fn (array $i) => [$i['group'], (float) $i['mark']])),
            ];
        } elseif ($e->status === EvaluationStatus::Pp2Done) {
            $final = $scorer->final($e);
            $marks = [
                'source' => 'Sementara (belum diterbitkan)',
                'teras' => $final->teras,
                'jalur' => $final->jalur,
                'bonus' => null,
                'total' => $final->base(),
                'groups' => self::groupSums(collect($final->items)->map(fn ($i) => [$i->group, $i->mark])),
            ];
        }

        return [
            'staff_no' => $e->pyd->staff_no,
            'name' => $e->pyd->name,
            'faculty' => $e->pyd->faculty?->name,
            'department' => $e->pyd->department?->name,
            'position' => $e->position,
            'grade' => $e->grade?->value,
            // The jalur code (J1..J4). Not "jalur": that key is the JALUR mark, from $marks below.
            'jalur_code' => $e->jalur?->value,
            'status' => $e->status,
            'pp1' => $e->pp1?->name,
            'pp2' => $e->pp2?->name,
            'submitted_at' => $e->submitted_at,
            'pp1_submitted_at' => $e->pp1_submitted_at,
            'pp2_submitted_at' => $e->pp2_submitted_at,
            'published_at' => $e->published_at,
            ...$marks,
        ];
    }

    /**
     * @param  Collection<int, array{0: string, 1: float}>  $items  [group, mark]
     * @return array<string, float> TERAS group => mark
     */
    private static function groupSums(Collection $items): array
    {
        $sums = array_fill_keys(self::TERAS_GROUPS, 0.0);

        foreach ($items as [$group, $mark]) {
            if (array_key_exists($group, $sums)) {
                $sums[$group] += $mark;
            }
        }

        return $sums;
    }

    /** @return array<string, string> */
    private static function describeFilters(array $filters): array
    {
        $described = [];

        if ($id = $filters['faculty_id'] ?? null) {
            $described['Fakulti'] = Faculty::find($id)?->name ?? (string) $id;
        }
        if ($id = $filters['department_id'] ?? null) {
            $described['Jabatan'] = Department::find($id)?->name ?? (string) $id;
        }
        if ($grade = $filters['grade'] ?? null) {
            $described['Gred'] = Grade::tryFrom($grade)?->value ?? $grade;
        }
        if ($jalur = $filters['jalur'] ?? null) {
            $described['Jalur'] = Jalur::tryFrom($jalur)?->getLabel() ?? $jalur;
        }
        if ($status = $filters['status'] ?? null) {
            $described['Status'] = EvaluationStatus::tryFrom($status)?->label() ?? $status;
        }

        return $described;
    }

    // ------------------------------------------------------------------ summary

    /** Rows with a published (frozen) mark. */
    public function published(): Collection
    {
        return $this->rows->where('status', EvaluationStatus::Published)->whereNotNull('total')->values();
    }

    /** @return array<string, int> status label => count, in workflow order */
    public function statusCounts(): array
    {
        $counts = [];

        foreach (EvaluationStatus::cases() as $status) {
            $counts[$status->label()] = $this->rows->where('status', $status)->count();
        }

        return $counts;
    }

    /** @return array{count: int, average: ?float, median: ?float, highest: ?float, lowest: ?float} */
    public function publishedStats(): array
    {
        $totals = $this->published()->pluck('total')->map(fn ($t) => (float) $t)->sort()->values();

        return [
            'count' => $totals->count(),
            'average' => $totals->isEmpty() ? null : round($totals->avg(), 2),
            'median' => $totals->isEmpty() ? null : round((float) $totals->median(), 2),
            'highest' => $totals->max(),
            'lowest' => $totals->min(),
        ];
    }

    /** @return array<string, int> band label => count of published marks */
    public function bands(): array
    {
        $counts = [];

        foreach (self::BANDS as $index => [$label, $lower]) {
            $upper = self::BANDS[$index - 1][1] ?? null;
            $counts[$label] = $this->published()
                ->filter(fn (array $r) => ($lower === null || $r['total'] >= $lower) && ($upper === null || $r['total'] < $upper))
                ->count();
        }

        return $counts;
    }

    /** @return array<string, array{count: int, average: ?float}> published marks grouped by a row key */
    public function averagesBy(string $key): array
    {
        return $this->published()
            ->groupBy(fn (array $r) => $r[$key] ?? '—')
            ->sortKeys()
            ->map(fn (Collection $rows) => ['count' => $rows->count(), 'average' => round($rows->avg('total'), 2)])
            ->all();
    }
}
