<?php

namespace Tests\Support;

use App\Enums\ScoringMethod;
use App\Scoring\ComponentInput;
use App\Scoring\RowDecision;
use App\Scoring\ScoringInput;
use App\Scoring\ScoringRow;

/**
 * Turns a case from tests/Fixtures/scoring_cases.json into a ScoringInput, using the same rules
 * as EvaluationScorer: shared components read another component's records, fixed-criteria
 * components get one row per criterion.
 *
 * The fixture's expected results were produced by running the Python prototype's calc() on the
 * same case (generator: tests/Fixtures/make_scoring_cases.py). Plain PHP, no Laravel needed.
 */
final class ScoringCases
{
    /** @var array<string, mixed>|null */
    private static ?array $rubric = null;

    /** @return array<string, mixed> */
    public static function rubric(): array
    {
        return self::$rubric ??= json_decode(file_get_contents(__DIR__.'/../../database/data/teras_jalur_2026.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../Fixtures/scoring_cases.json'), true, flags: JSON_THROW_ON_ERROR)['cases'];
    }

    /** @param  array<string, mixed>  $case */
    public static function toInput(array $case, array $rubric): ScoringInput
    {
        $gradeIndex = array_search($case['grade'], $rubric['grades'], true);
        $groups = ['I', 'II', 'III', 'IV', 'V', 'B', $case['jalur']];
        $components = [];

        foreach ($rubric['sections'] as $section) {
            if (! in_array($section['group'], $groups, true)) {
                continue;
            }

            $code = $section['id'];
            $decisions = $case['decisions'][$code] ?? [];
            $review = $case['component_reviews'][$code] ?? [];

            if ($section['criteria']) {
                $byId = array_column($case['records'][$code] ?? [], null, 'id');
                $rows = [];
                foreach ($section['criteria'] as $i => $criterion) {
                    $rows[] = new ScoringRow((string) $i, $criterion, $byId[(string) $i]['fields'] ?? [], self::decision($decisions[(string) $i] ?? null));
                }
            } else {
                $source = $section['share'] ?: $code;
                $rows = array_map(
                    fn (array $r) => new ScoringRow($r['id'], $r['title'], $r['fields'] + ['title' => $r['title']], self::decision($decisions[$r['id']] ?? null)),
                    $case['records'][$source] ?? [],
                );
            }

            $components[] = new ComponentInput(
                code: $code,
                group: $section['group'],
                method: ScoringMethod::from($section['method']),
                weight: (float) $section['weights'][$gradeIndex],
                minimum: (int) $section['minimum'],
                hasCriteria: (bool) $section['criteria'],
                rows: $rows,
                emptyConfirmed: (bool) ($review['empty_confirmed'] ?? false),
                overallScore: $review['overall'] ?? null,
            );
        }

        return new ScoringInput($case['grade'], (float) $case['teaching_target'], $components, $case['settings']);
    }

    private static function decision(?array $d): ?RowDecision
    {
        return $d === null ? null : new RowDecision($d['status'], $d['score'], $d['note']);
    }
}
