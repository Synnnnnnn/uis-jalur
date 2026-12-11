<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\User;
use Database\Seeders\ComponentSeeder;
use Livewire\Livewire;

/*
| Each stage (PYD, PP1, PP2) acts only while the cycle is Dibuka, the stage's switch is on and
| now is inside its dates, as in the Python prototype's window(). Stages are independent.
*/

function windowCycle(array $attributes = []): Cycle
{
    return Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Open,
        ...$attributes,
    ]);
}

it('opens every stage by default once the cycle is Dibuka', function () {
    $cycle = windowCycle();

    expect($cycle->windowIsOpen('pyd'))->toBeTrue()
        ->and($cycle->windowIsOpen('pp1'))->toBeTrue()
        ->and($cycle->windowIsOpen('pp2'))->toBeTrue()
        ->and(windowCycle(['title' => 'Draf', 'status' => CycleStatus::Draft])->windowIsOpen('pyd'))->toBeFalse();
});

it('closes a stage by its date, without touching the others', function () {
    $cycle = windowCycle(['pp1_closes_at' => now()->subDay()]);

    expect($cycle->windowIsOpen('pyd'))->toBeTrue()
        ->and($cycle->windowIsOpen('pp1'))->toBeFalse()
        ->and($cycle->windowIsOpen('pp2'))->toBeTrue();
});

it('follows each stage\'s own dates, like the old system\'s periods', function () {
    $cycle = windowCycle([
        'pyd_opens_at' => '2026-01-01 08:00', 'pyd_closes_at' => '2026-01-31 23:59',
        'pp1_opens_at' => '2026-02-01 08:00', 'pp1_closes_at' => '2026-02-15 23:59',
        'pp2_opens_at' => '2026-02-16 08:00', 'pp2_closes_at' => '2026-02-28 23:59',
    ]);

    $this->travelTo('2026-01-20 10:00');
    expect([$cycle->windowIsOpen('pyd'), $cycle->windowIsOpen('pp1'), $cycle->windowIsOpen('pp2')])->toBe([true, false, false]);

    $this->travelTo('2026-02-10 10:00');
    expect([$cycle->windowIsOpen('pyd'), $cycle->windowIsOpen('pp1'), $cycle->windowIsOpen('pp2')])->toBe([false, true, false]);

    $this->travelTo('2026-02-20 10:00');
    expect([$cycle->windowIsOpen('pyd'), $cycle->windowIsOpen('pp1'), $cycle->windowIsOpen('pp2')])->toBe([false, false, true]);
});

it('stops the lecturer from editing after the PYD period has closed', function () {
    $this->seed(ComponentSeeder::class);
    $cycle = windowCycle(['pyd_closes_at' => now()->subDay()]);
    $pyd = User::factory()->create(['grade' => Grade::DK45]);
    $evaluation = app(OpenEvaluation::class)->open($cycle, $pyd);
    $evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32]);

    Livewire::actingAs($pyd)
        ->test('pages::lnpt.fill', ['evaluation' => $evaluation])
        ->call('openRecord', Component::where('code', 'I-A')->value('id'))
        ->assertForbidden();
});

it('tells the lecturer why their LNPT is read-only, with the dates', function () {
    $this->seed(ComponentSeeder::class);
    $pyd = User::factory()->create(['grade' => Grade::DK45]);

    $closed = windowCycle(['pyd_opens_at' => '2026-01-01', 'pyd_closes_at' => '2026-03-31']);
    $this->travelTo('2026-04-15 10:00');
    $this->actingAs($pyd)->get(route('lnpt.fill', app(OpenEvaluation::class)->open($closed, $pyd)))
        ->assertOk()
        ->assertSee('Tempoh penghantaran LNPT telah ditutup pada 31/03/2026');

    $later = windowCycle(['title' => 'LNPT 2027', 'period_start' => '2027-01-01', 'period_end' => '2027-12-31', 'pyd_opens_at' => '2027-02-01']);
    $this->actingAs($pyd)->get(route('lnpt.fill', app(OpenEvaluation::class)->open($later, $pyd)))
        ->assertOk()
        ->assertSee('Tempoh pengisian LNPT bermula pada 01/02/2027');
});

it('ignores the old on/off switches left in a cycle\'s settings', function () {
    $cycle = windowCycle(['settings' => ['pyd_open' => false, 'min_policy' => 'warn']]); // saved before the switches were removed

    expect($cycle->windowIsOpen('pyd'))->toBeTrue()
        ->and($cycle->pp1Weight())->toBe(0.5);
});

it('says why a stage is closed', function () {
    $this->travelTo('2026-12-10 14:00');

    $cycle = windowCycle([
        'pyd_opens_at' => '2026-01-15 12:00', 'pyd_closes_at' => '2026-02-15 12:00',
        'pp1_opens_at' => '2027-01-05 08:00',
    ]);

    expect($cycle->windowNotice('pyd'))->toBe('Tempoh telah tamat. Tempoh PYD: 15/01/2026 hingga 15/02/2026.')
        ->and($cycle->windowNotice('pp1'))->toBe('Belum dibuka. Tempoh PP1: 05/01/2027 hingga tiada had.')
        ->and(windowCycle()->windowNotice('pyd'))->toBeNull();
});

it('treats the stage dates as whole days', function () {
    $cycle = windowCycle(['pp1_opens_at' => '2026-12-17', 'pp1_closes_at' => '2026-12-17']);

    $this->travelTo('2026-12-16 23:59');
    expect($cycle->windowIsOpen('pp1'))->toBeFalse();

    $this->travelTo('2026-12-17 00:00');
    expect($cycle->windowIsOpen('pp1'))->toBeTrue();

    $this->travelTo('2026-12-17 23:59');
    expect($cycle->windowIsOpen('pp1'))->toBeTrue();

    $this->travelTo('2026-12-18 00:00');
    expect($cycle->windowIsOpen('pp1'))->toBeFalse();
});
