<?php

use App\Filament\Pages\Weights;
use App\Models\Evaluation;
use App\Models\User;
use Livewire\Livewire;

it('compares the same bot submissions across twenty simulation-only templates', function () {
    $this->actingAs(User::factory()->admin()->create());
    expect(Weights::canAccess())->toBeFalse();
    $this->app->detectEnvironment(fn () => 'local');
    $page = Livewire::test(Weights::class)->call('simulate')->assertSee('T20');
    $report = $page->get('report');
    $rows = $report['results'];
    expect($rows)->toHaveCount(20)
        ->and($report['components'])->toBe(17000)
        ->and($report['records'])->toBeGreaterThan(10000)
        ->and($rows['T01']['drift'])->toBeLessThan(1e-10);
    $previous = 0;
    foreach ($rows as $row) {
        expect($row['groups'])->toHaveCount(20)
            ->and($row['p95'])->toBeGreaterThanOrEqual($previous)
            ->and($row['max'])->toBeGreaterThanOrEqual($row['p95'])
            ->and($row['mean'])->toBeBetween(0, 100);
        $previous = $row['p95'];
    }
    $page->set('selected', 'T04')->assertSee('Pilihan simulasi · T04')
        ->call('simulate')->assertSet('seed', 2027)->assertSet('selected', 'T04');
    expect($page->get('report')['records'])->not->toBe($report['records'])
        ->and(Evaluation::count())->toBe(0);
});
