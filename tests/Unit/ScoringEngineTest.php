<?php

use App\Scoring\ScoringEngine;
use Tests\Support\ScoringCases;

/*
| The PHP engine must give the same result as the Python prototype's calc().
| tests/Fixtures/scoring_cases.json holds 204 cases (4 readable personas + 200 random ones)
| whose expected results were produced by running the prototype itself.
*/

function scoringEngine(): ScoringEngine
{
    return new ScoringEngine(require __DIR__.'/../../config/lnpt.php');
}

dataset('prototype cases', function () {
    $cases = [];
    foreach (ScoringCases::all() as $case) {
        $cases[$case['name']] = [$case];
    }

    return $cases;
});

it('matches the Python prototype', function (array $case) {
    $result = scoringEngine()->score(ScoringCases::toInput($case, ScoringCases::rubric()));
    $expected = $case['expected'];

    expect(array_keys($result->items))->toBe(array_keys($expected['items']));

    foreach ($expected['items'] as $code => $item) {
        $got = $result->items[$code];

        expect($got->mark)->toEqualWithDelta($item['mark'], 1e-9, "{$code} mark")
            ->and($got->max)->toEqual($item['max'], "{$code} max")
            ->and($got->acceptedCount)->toBe($item['count'], "{$code} accepted count");

        if ($item['proposal'] !== null) {
            expect($got->proposal)->toEqualWithDelta($item['proposal'], 1e-9, "{$code} bonus proposal");
        }
    }

    expect($result->teras)->toEqualWithDelta($expected['teras'], 1e-9)
        ->and($result->jalur)->toEqualWithDelta($expected['jalur'], 1e-9)
        ->and($result->warnings)->toBe($expected['warnings'])
        ->and($result->incomplete)->toBe($expected['incomplete']);
})->with('prototype cases');

it('gives the readable personas the totals the prototype gives them', function (string $name, float $total) {
    $case = collect(ScoringCases::all())->firstWhere('name', $name);
    $result = scoringEngine()->score(ScoringCases::toInput($case, ScoringCases::rubric()));

    expect(round($result->base(), 2))->toBe($total)
        ->and($result->isComplete())->toBeTrue();
})->with([
    ['Pensyarah Kanan DK52, J1, all complete', 77.79],
    ['Profesor Madya DK54, J2, category indexing', 63.23],
    ['Ketua Jabatan DK45, J3, below minimum with factor policy', 61.60],
    ['Pensyarah Muda DK41, J4, one record rejected', 51.90],
]);
