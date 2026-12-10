<?php

namespace App\Scoring;

use App\Enums\ScoringMethod;

/**
 * TERAS + JALUR scoring engine.
 *
 * A line-by-line port of calc() in the Python prototype (LNPT_UIS/app.py), which acts as the
 * reference implementation: tests/Unit/ScoringEngineTest.php checks this class against cases
 * whose expected marks were produced by running the Python code. If you change a rule here,
 * the change must be deliberate (and the test cases regenerated or updated).
 *
 * Pure PHP on purpose: no database, no Laravel helpers. EvaluationScorer builds the input.
 *
 * Rules still marked provisional in the prototype README are kept as they were:
 * continuous I-A bands, empty I-B source = 0, J2-B2 count/category policy, minimum
 * activities warn/factor policy, bonus is a proposal only.
 */
final class ScoringEngine
{
    private const STUDENT_EVALUATION = 'Penilaian pelajar';

    private const OBSERVATION = 'Pencerapan PdP';

    /**
     * @param  array<string, mixed>  $lookups  the contents of config/lnpt.php
     */
    public function __construct(private readonly array $lookups) {}

    public function score(ScoringInput $input): ScoreResult
    {
        $items = [];
        $warnings = [];
        $incomplete = [];

        foreach ($input->components as $component) {
            $code = $component->code;
            $method = $component->method;
            $weight = $component->weight;

            // 1. Walk the rows: collect accepted rows and note anything the evaluator still owes.
            $accepted = [];
            $scores = [];

            foreach ($component->rows as $row) {
                $decision = $row->decision;

                if ($decision === null || ! in_array($decision->status, ['valid', 'invalid'], true)) {
                    $incomplete[] = "{$code} / {$row->title}";
                }

                if ($decision?->isValid()) {
                    $accepted[] = $row;

                    if ($method === ScoringMethod::Average) {
                        if ($this->isRubricScore($decision->score)) {
                            $scores[] = (int) $decision->score;
                        } else {
                            $incomplete[] = "{$code} / skor {$row->title}";
                        }
                    }
                }

                if ($decision?->isInvalid() && trim($decision->note) === '') {
                    $incomplete[] = "{$code} / sebab penolakan";
                }
            }

            if ($component->hasCriteria && count($accepted) !== count($component->rows)) {
                $incomplete[] = "{$code} / semua kriteria mesti dinilai";
            }

            if ($component->rows === [] && $method !== ScoringMethod::Bonus && ! $component->emptyConfirmed) {
                $incomplete[] = "{$code} / sahkan tiada rekod";
            }

            // 2. Turn accepted rows into a mark, per method.
            [$mark, $detail] = match ($method) {
                ScoringMethod::Average => $this->average($scores, $weight),
                ScoringMethod::Teach => $this->teach($accepted, $input->teachingTarget, $weight),
                ScoringMethod::Quality => $this->quality($code, $accepted, $weight, $warnings),
                ScoringMethod::Ubp => $this->ubp($accepted, $input->grade, $weight),
                ScoringMethod::Research => $this->research($accepted, $weight),
                ScoringMethod::Output => $this->output($accepted, $input->grade, $weight),
                ScoringMethod::PubQuality => $this->pubQuality($accepted, $input->grade, $weight),
                ScoringMethod::Cpd => $this->cpd($accepted, $weight),
                ScoringMethod::Grant => $this->grant($accepted, $input->grade, $weight),
                ScoringMethod::Impact => $this->impact($code, $component, $accepted, $weight, $incomplete),
                ScoringMethod::PubCount => $this->pubCount($accepted, $input->grade, $weight),
                ScoringMethod::PubIndex => $this->pubIndex($code, $accepted, $input, $weight, $warnings),
                ScoringMethod::Bonus => [0.0, 'Cadangan penilai (bukan markah akhir)'],
            };

            // Bonus is only a proposal: the admin approves the actual amount at publication.
            if ($method === ScoringMethod::Bonus) {
                $proposed = $this->num($component->overallScore);

                if ($proposed > $weight) {
                    $incomplete[] = "{$code} / cadangan melebihi had";
                }

                if ($proposed > 0 && $accepted === []) {
                    $incomplete[] = "{$code} / bonus memerlukan pencapaian sah";
                }

                $items[$code] = new ComponentScore(
                    $code, $component->group, 0.0, $weight, $detail, count($accepted), $this->cap($proposed, $weight),
                );

                continue;
            }

            // 3. JALUR minimum activities: warn, or (policy "factor") scale the mark down.
            if ($component->minimum > 0 && count($accepted) < $component->minimum) {
                $warnings[] = sprintf('%s: %d/%d rekod minimum.', $code, count($accepted), $component->minimum);

                if ($input->setting('min_policy', 'warn') === 'factor') {
                    $mark *= count($accepted) / $component->minimum;
                    $detail .= ' × faktor minimum';
                }
            }

            $items[$code] = new ComponentScore(
                $code, $component->group, $this->cap($mark, $weight), $weight, $detail, count($accepted),
            );
        }

        $teras = 0;
        $jalur = 0;

        foreach ($input->components as $component) {
            if ($component->isTeras()) {
                $teras += $items[$component->code]->mark;
            } elseif ($component->isJalur()) {
                $jalur += $items[$component->code]->mark;
            }
        }

        return new ScoreResult($items, (float) $teras, (float) $jalur, $warnings, $incomplete);
    }

    // ----------------------------------------------------------------- methods

    /** Evaluator scores each accepted record 1..5; mark = average / 5 × weight. */
    private function average(array $scores, float $weight): array
    {
        $avg = $this->avg($scores);

        return [$avg / 5 * $weight, sprintf('Purata %s/5 × %s', $this->f2($avg), $this->g($weight))];
    }

    /** I-A: accepted hours as % of the individual target, mapped to rubric score 1..5. */
    private function teach(array $rows, float $target, float $weight): array
    {
        $hours = 0;
        foreach ($rows as $row) {
            $hours += $this->num($row->field('hours'));
        }
        $target = $this->num($target);
        $percent = $target ? $hours / $target * 100 : 0;

        $score = match (true) {
            $percent >= 100 => 5,
            $percent >= 95 => 4,
            $percent >= 85 => 3,
            $percent >= 70 => 2,
            $hours > 0 => 1,
            default => 0,
        };

        return [$score / 5 * $weight, sprintf('%s/%s jam = %s%%; skor %d/5', $this->g($hours), $this->g($target), $this->f2($percent), $score)];
    }

    /** I-B: average of student-evaluation scores and observation scores, 50:50. */
    private function quality(string $code, array $rows, float $weight, array &$warnings): array
    {
        $students = [];
        $observations = [];

        foreach ($rows as $row) {
            if ($row->field('kind') === self::STUDENT_EVALUATION) {
                $students[] = $this->num($row->field('value'));
            } elseif ($row->field('kind') === self::OBSERVATION) {
                $observations[] = $this->num($row->field('value'));
            }
        }

        if ($students === [] || $observations === []) {
            $warnings[] = "{$code}: sumber skor tidak lengkap; sumber kosong = 0 dalam prototaip.";
        }

        $a = $this->avg($students);
        $b = $this->avg($observations);

        return [($a + $b) / 2 / 5 * $weight, sprintf('Pelajar %s, pencerapan %s (50:50)', $this->f2($a), $this->f2($b))];
    }

    /** II-A: supervision units (by level and Utama/Bersama role) against the grade target. */
    private function ubp(array $rows, string $grade, float $weight): array
    {
        $units = $this->lookups['supervision_units'];
        $total = 0;

        foreach ($rows as $row) {
            $level = $row->field('level');

            if (is_string($level) && isset($units[$level])) {
                $total += $units[$level][$row->field('role') === 'Utama' ? 'utama' : 'bersama'];
            }
        }

        $target = $this->target('ubp', $grade);

        return [$total / $target * $weight, sprintf('%s/%s UBP × %s', $this->g($total), $this->g($target), $this->g($weight))];
    }

    /** III-A: Ketua and Ahli = 5, Ketua = 4, Ahli ≥ 2 = 3, Ahli = 2, Proposal = 1. */
    private function research(array $rows, float $weight): array
    {
        $ketua = $this->countWhere($rows, 'role', 'Ketua');
        $ahli = $this->countWhere($rows, 'role', 'Ahli');
        $proposal = $this->countWhere($rows, 'role', 'Proposal');

        $score = match (true) {
            $ketua > 0 && $ahli > 0 => 5,
            $ketua > 0 => 4,
            $ahli >= 2 => 3,
            $ahli > 0 => 2,
            $proposal > 0 => 1,
            default => 0,
        };

        return [$score / 5 * $weight, sprintf('Ketua %d, ahli %d, proposal %d; skor %d/5', $ketua, $ahli, $proposal, $score)];
    }

    /** III-B: number of accepted outputs as a share of the grade target, banded to 1..5. */
    private function output(array $rows, string $grade, float $weight): array
    {
        $count = count($rows);
        $target = $this->target('output', $grade);
        $ratio = $count / $target;

        $score = match (true) {
            $ratio >= 1 => 5,
            $ratio >= .8 => 4,
            $ratio >= .6 => 3,
            $ratio >= .4 => 2,
            $ratio > 0 => 1,
            default => 0,
        };

        return [$score / 5 * $weight, sprintf('%d/%s output; skor %d/5', $count, $this->g($target), $score)];
    }

    /**
     * III-C: quality publication units against the grade target.
     * Scopus/WoS = 2; MyCite, case study, SINTA 1–2 = 1; MyJurnal and SINTA 3–6 = 1 for DK41 only.
     */
    private function pubQuality(array $rows, string $grade, float $weight): array
    {
        $isLowestGrade = $grade === $this->lookups['grades'][0];
        $total = 0;

        foreach ($rows as $row) {
            $index = $row->field('index');

            $total += match (true) {
                in_array($index, ['Scopus', 'WoS'], true) => 2,
                in_array($index, ['MyCite', 'Kajian Kes', 'SINTA 1', 'SINTA 2'], true) => 1,
                $isLowestGrade && in_array($index, ['MyJurnal', 'SINTA 3', 'SINTA 4', 'SINTA 5', 'SINTA 6'], true) => 1,
                default => 0,
            };
        }

        $target = $this->target('pubquality', $grade);

        return [$total / $target * $weight, sprintf('%s/%s unit penerbitan berkualiti × %s', $this->g($total), $this->g($target), $this->g($weight))];
    }

    /** IV-A: training hours against 40. */
    private function cpd(array $rows, float $weight): array
    {
        $hours = 0;
        foreach ($rows as $row) {
            $hours += $this->num($row->field('hours'));
        }
        $target = $this->lookups['cpd_hours_target'];

        return [$hours / $target * $weight, sprintf('%s/%s jam × %s', $this->g($hours), $this->g($target), $this->g($weight))];
    }

    /** J2-A1: grant units (Ketua = 2, otherwise 1) against the grade target. */
    private function grant(array $rows, string $grade, float $weight): array
    {
        $total = 0;
        foreach ($rows as $row) {
            $total += $row->field('role') === 'Ketua' ? 2 : 1;
        }
        $target = $this->target('grant', $grade);

        return [$total / $target * $weight, sprintf('%d/%s unit geran × %s', $total, $this->g($target), $this->g($weight))];
    }

    /** J2-A2: one overall 1..5 score given by the evaluator, only if any record was accepted. */
    private function impact(string $code, ComponentInput $component, array $rows, float $weight, array &$incomplete): array
    {
        $score = $this->num($component->overallScore);

        if ($rows !== [] && ! in_array($score, [1.0, 2.0, 3.0, 4.0, 5.0], true)) {
            $incomplete[] = "{$code} / skor keseluruhan";
        }

        $mark = $rows === [] ? 0.0 : $score / 5 * $weight;

        return [$mark, sprintf('Skor %s/5 × %s', $this->g($score), $this->g($weight))];
    }

    /** J2-B1: number of accepted publications against the grade target. */
    private function pubCount(array $rows, string $grade, float $weight): array
    {
        $count = count($rows);
        $target = $this->target('pubcount', $grade);

        return [$count / $target * $weight, sprintf('%d/%s penerbitan × %s', $count, $this->g($target), $this->g($weight))];
    }

    /**
     * J2-B2: MyCite and Scopus/WoS/ERA counts against the grade's two targets.
     * Policy "count" (default) adds both counts; policy "category" caps each category and lets
     * extra high-index papers count double towards a missing MyCite (a proposal, not official).
     */
    private function pubIndex(string $code, array $rows, ScoringInput $input, float $weight, array &$warnings): array
    {
        $myCite = $this->countWhere($rows, 'index', 'MyCite');
        $high = 0;
        foreach ($rows as $row) {
            if (in_array($row->field('index'), ['Scopus', 'WoS', 'ERA'], true)) {
                $high++;
            }
        }

        ['mycite' => $targetMyCite, 'high' => $targetHigh] = $this->lookups['targets']['pubindex'][$input->grade];

        if ($input->setting('index_policy', 'count') === 'category') {
            $n = min($targetMyCite, $myCite + 2 * max(0, $high - $targetHigh)) + min($targetHigh, $high);
            $detail = sprintf('Kategori (lebihan Scopus/WoS/ERA ×2): MyCite %d/%d, tinggi %d/%d', $myCite, $targetMyCite, $high, $targetHigh);
        } else {
            $n = $myCite + $high;
            $detail = sprintf('Bilangan: MyCite %d/%d, Scopus/WoS/ERA %d/%d', $myCite, $targetMyCite, $high, $targetHigh);
        }

        if ($myCite < $targetMyCite || $high < $targetHigh) {
            $warnings[] = "{$code}: semak pemenuhan kategori indeksasi.";
        }

        return [$n / ($targetMyCite + $targetHigh) * $weight, $detail];
    }

    // ----------------------------------------------------------------- helpers

    /**
     * Same as num() in the prototype: a finite, non-negative number, otherwise 0.
     */
    private function num(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            $number = (float) $value;
        } elseif (is_string($value) && is_numeric(trim($value))) {
            $number = (float) trim($value);
        } else {
            return 0.0;
        }

        return is_finite($number) && $number >= 0 ? $number : 0.0;
    }

    /** A valid rubric score is exactly 1, 2, 3, 4 or 5 (int or digit string). */
    private function isRubricScore(mixed $score): bool
    {
        return (is_int($score) && $score >= 1 && $score <= 5)
            || (is_string($score) && in_array($score, ['1', '2', '3', '4', '5'], true));
    }

    private function avg(array $values): float
    {
        return $values === [] ? 0.0 : array_sum($values) / count($values);
    }

    private function cap(float $value, float $max): float
    {
        return max(0.0, min($value, $max));
    }

    private function target(string $key, string $grade): float
    {
        return (float) $this->lookups['targets'][$key][$grade];
    }

    private function countWhere(array $rows, string $field, string $value): int
    {
        return count(array_filter($rows, fn (ScoringRow $row) => $row->field($field) === $value));
    }

    private function f2(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /** Short number for display: 12.0 -> "12", 2.5 -> "2.5". */
    private function g(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
    }
}
