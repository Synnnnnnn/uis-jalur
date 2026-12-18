<?php

namespace App\Support;

use App\Enums\ScoringMethod;
use App\Scoring\ComponentInput;
use App\Scoring\RowDecision;
use App\Scoring\ScoringEngine;
use App\Scoring\ScoringInput;
use App\Scoring\ScoringRow;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class WeightSimulation
{
    public function __construct(private ScoringEngine $engine) {}

    public function run(int $seed): array
    {
        $random = new Randomizer(new Mt19937($seed));
        $rubric = json_decode(file_get_contents(database_path('data/teras_jalur_2026.json')), true, flags: JSON_THROW_ON_ERROR);
        $records = $components = 0;
        $results = [];
        foreach ($rubric['grades'] as $index => $grade) {
            foreach (config('lnpt.teaching_target_range') as $track => $range) {
                $sections = array_filter($rubric['sections'], fn ($s) => $s['group'] !== 'B'
                    && (! str_starts_with($s['group'], 'J') || $s['group'] === $track));
                $templates = $this->templates($sections, $index, $track);
                for ($i = 0; $i < 50; $i++) {
                    [$before, $after, $count] = $this->submit($random, $sections, $index, $grade, $range);
                    $records += $count;
                    $components += count($before->items);
                    foreach ($templates as $id => $template) {
                        $score = $change = 0;
                        // Every non-bonus method scales linearly with its component maximum.
                        foreach ($before->items as $code => $item) {
                            $factor = $template['weights'][$code] / $item->max;
                            $score += $item->mark * $factor;
                            $change += ($after->items[$code]->mark - $item->mark) * $factor;
                        }
                        $results[$id] ??= $template + ['scores' => [], 'changes' => [], 'drift' => [], 'groups' => []];
                        $results[$id]['scores'][] = $score;
                        $results[$id]['changes'][] = abs($change);
                        $results[$id]['drift'][] = abs($score - $before->base());
                        $results[$id]['groups'][$grade.' / '.$track][] = abs($change);
                    }
                }
            }
        }

        foreach ($results as &$row) {
            $scores = $row['scores'];
            $changes = $row['changes'];
            sort($changes);
            $mean = $this->mean($scores);
            $row['mean'] = $mean;
            $row['sd'] = sqrt($this->mean(array_map(fn ($x) => ($x - $mean) ** 2, $scores)));
            $row['delta'] = $this->mean($changes);
            $row['p95'] = $changes[(int) ceil(.95 * count($changes)) - 1];
            $row['max'] = max($changes);
            $row['drift'] = $this->mean($row['drift']);
            $row['groups'] = array_map($this->mean(...), $row['groups']);
            arsort($row['groups']);
            unset($row['scores'], $row['changes'], $row['weights']);
        }
        unset($row);
        uasort($results, fn ($a, $b) => [$a['p95'], $a['delta']] <=> [$b['p95'], $b['delta']]);

        return compact('results', 'records', 'components');
    }

    private function mean(array $values): float
    {
        return array_sum($values) / count($values);
    }

    private function templates(array $sections, int $index, string $track): array
    {
        $templates = [];
        $sizes = array_count_values(array_map(fn ($s) => $s['group'] === $track ? 'jalur' : 'teras', $sections));
        foreach ([60, 50, 55, 65, 70] as $teras) {
            foreach ([0, 25, 50, 100] as $blend) {
                $weights = [];
                foreach ($sections as $s) {
                    $jalur = $s['group'] === $track;
                    $share = $s['weights'][$index] / ($jalur ? 40 : 60);
                    $equal = 1 / $sizes[$jalur ? 'jalur' : 'teras'];
                    $weights[$s['id']] = ($jalur ? 100 - $teras : $teras)
                        * ($share + ($equal - $share) * $blend / 100);
                }
                $templates['T'.sprintf('%02d', count($templates) + 1)] = compact('teras', 'blend', 'weights');
            }
        }

        return $templates;
    }

    private function submit(Randomizer $rng, array $sections, int $index, string $grade, array $range): array
    {
        $sources = $ids = [];
        $ability = $rng->getInt(1, 5);
        $levels = array_keys(config('lnpt.supervision_units'));
        foreach ($sections as $s) {
            if ($s['share']) {
                continue;
            }
            $code = $s['id'];
            $n = count($s['criteria'] ?? []) ?: $rng->getInt(1, 7);
            for ($j = 0; $j < $n; $j++) {
                $id = $code.'-'.$j;
                if (empty($s['criteria'])) {
                    $ids[] = $id;
                }
                $score = min(5, max(1, $ability + $rng->getInt(-2, 2)));
                $fields = [
                    'hours' => $rng->getInt(3, 12),
                    'kind' => $j % 2 ? 'Pencerapan PdP' : 'Penilaian pelajar',
                    'value' => $score,
                    'level' => $levels[$rng->getInt(0, count($levels) - 1)],
                    'role' => $code === 'II-A' ? ['Utama', 'Bersama'][$rng->getInt(0, 1)] : ['Ketua', 'Ahli'][$rng->getInt(0, 1)],
                    'index' => ['MyCite', 'Scopus', 'MyJurnal'][$rng->getInt(0, 2)],
                ];
                $sources[$code][] = new ScoringRow($id, $id, $fields, new RowDecision('valid', $score));
            }
        }

        $reject = $ids[$rng->getInt(0, count($ids) - 1)];
        $target = $rng->getInt($range['min'], $range['max']);
        $pair = [];
        foreach ([false, true] as $stress) {
            $inputs = [];
            foreach ($sections as $s) {
                $rows = $sources[$s['share'] ?: $s['id']];
                foreach ($rows as $key => $row) {
                    if ($stress && $row->id === $reject) {
                        $rows[$key] = new ScoringRow($reject, $reject, $row->fields, new RowDecision('invalid', null, 'Simulasi'));
                    }
                }
                $inputs[] = new ComponentInput($s['id'], $s['group'], ScoringMethod::from($s['method']),
                    $s['weights'][$index], $s['minimum'] ?? 0, ! empty($s['criteria']), $rows, false, $ability);
            }
            $pair[] = $this->engine->score(new ScoringInput($grade, $target, $inputs));
        }

        return [$pair[0], $pair[1], count($ids)];
    }
}
