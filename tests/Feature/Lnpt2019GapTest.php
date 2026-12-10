<?php

use App\Enums\CycleStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\RecordSource;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\User;
use App\Reports\GapReport;
use Database\Seeders\ComponentSeeder;
use Database\Seeders\Lnpt2019MappingSeeder;
use Tests\TestCase;

/*
| The 2019 -> TERAS + JALUR conversion, using the shipped template's example lecturer
| (staff 12345, DK45, Mod C -> J3). Expected marks were worked out from the rubric by hand.
*/

beforeEach(function () {
    $this->seed([ComponentSeeder::class, Lnpt2019MappingSeeder::class]);

    $this->cycle = Cycle::create([
        'title' => 'Ujian 2019',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2019-01-01',
        'period_end' => '2019-12-31',
        'status' => CycleStatus::Draft,
    ]);

    $this->lecturer = User::factory()->create(['staff_no' => '12345', 'grade' => Grade::DK45]);
    $this->template = base_path('database/templates/lnpt_2019_template.csv');
});

function import2019(TestCase $test, string $file, array $options = [])
{
    return $test->artisan('lnpt:import-2019', ['file' => $file, '--cycle' => 'Ujian 2019', ...$options]);
}

function recordsIn(Evaluation $evaluation, string $code): int
{
    return Record::where('evaluation_id', $evaluation->id)
        ->where('component_id', Component::where('code', $code)->value('id'))
        ->where('source', RecordSource::Import2019)
        ->count();
}

it('converts the template lecturer into TERAS + JALUR records', function () {
    import2019($this, $this->template)->assertSuccessful();

    $evaluation = Evaluation::sole();

    expect($evaluation->jalur)->toBe(Jalur::J3) // Mod C
        ->and((float) $evaluation->teaching_target)->toBe(12.0) // lowest J3 target
        ->and((float) $evaluation->legacy_mark)->toBe(78.5)
        ->and($evaluation->legacy_mod)->toBe('C')
        ->and($evaluation->legacy_unmapped)->toBe(['A-II-1.1B' => 1])
        ->and(recordsIn($evaluation, 'I-A'))->toBe(2)
        ->and(recordsIn($evaluation, 'II-A'))->toBe(1)
        ->and(recordsIn($evaluation, 'III-B'))->toBe(1)
        ->and(recordsIn($evaluation, 'III-C'))->toBe(1)
        ->and(recordsIn($evaluation, 'III-A'))->toBe(1)
        ->and(recordsIn($evaluation, 'J3-A'))->toBe(1) // Bahagian B goes to J3 for a J3 lecturer
        ->and(recordsIn($evaluation, 'V-B'))->toBe(1)  // A-I-1 (not J4)
        ->and(recordsIn($evaluation, 'II-C'))->toBe(1);

    $sahsiah = Record::where('evaluation_id', $evaluation->id)
        ->where('component_id', Component::where('code', 'V-A')->value('id'))
        ->where('criterion_key', '0')
        ->sole();
    expect($sahsiah->data['import_2019'][0]['item'])->toBe('C');
});

it('replaces the earlier import when run again, and saves nothing on a dry run', function () {
    import2019($this, $this->template, ['--dry-run' => true])->assertSuccessful();
    expect(Evaluation::count())->toBe(0);

    import2019($this, $this->template)->assertSuccessful();
    import2019($this, $this->template)->assertSuccessful();

    expect(Record::where('source', RecordSource::Import2019)->count())->toBe(9)
        ->and(count(Record::whereNotNull('criterion_key')->get()->filter(fn ($r) => isset($r->data['import_2019']))))->toBe(2);
});

it('skips lecturers who are unknown or have no grade yet', function () {
    $this->lecturer->update(['grade' => null]);
    $file = tempnam(sys_get_temp_dir(), 'l19').'.csv';
    file_put_contents($file, "staff_no,mod,item,title\n12345,C,A-II-1.1,KOM101\n99999,A,A-II-1.1,KOM102\n");

    import2019($this, $file)->assertSuccessful();

    expect(Evaluation::count())->toBe(0);
});

it('sends khidmat ummah to J4-C for a J4 lecturer', function () {
    $file = tempnam(sys_get_temp_dir(), 'l19').'.csv';
    file_put_contents($file, "staff_no,jalur,item,title,role\n12345,J4,A-I-1,Program komuniti,Penganjur\n");

    import2019($this, $file)->assertSuccessful();

    $evaluation = Evaluation::sole();
    expect(recordsIn($evaluation, 'J4-C'))->toBe(1)->and(recordsIn($evaluation, 'V-B'))->toBe(0);
});

it('splits the 100 marks into automatic, needs-evaluator and no-data', function () {
    import2019($this, $this->template)->assertSuccessful();

    $report = app(GapReport::class)->forEvaluation(Evaluation::sole());
    $rows = collect($report['components'])->keyBy('code');
    $totals = $report['totals'];

    // I-A: 9 + 11 = 20 h against a 12 h target -> score 5 -> full 6 marks.
    expect($rows['I-A']['bucket'])->toBe(GapReport::AUTO)
        ->and($rows['I-A']['mark'])->toEqualWithDelta(6.0, 1e-9)
        ->and($rows['III-B']['sources'])->toBe(['Penerbitan ×1'])
        ->and($rows['I-B']['bucket'])->toBe(GapReport::GAP)       // student evaluation never collected
        ->and($rows['IV-A']['bucket'])->toBe(GapReport::GAP)      // CPD hours never collected
        ->and($rows['V-A']['bucket'])->toBe(GapReport::EVALUATOR) // sahsiah evidence, needs a score
        ->and($rows['J3-A']['bucket'])->toBe(GapReport::EVALUATOR)
        ->and($rows['J3-B']['bucket'])->toBe(GapReport::GAP)
        ->and($rows->has('B-I'))->toBeFalse();                    // bonus left out

    expect($totals['auto_mark'])->toEqualWithDelta(16.25, 1e-9)
        ->and($totals['auto_max'])->toEqualWithDelta(26.0, 1e-9)
        ->and($totals['evaluator_max'])->toEqualWithDelta(44.0, 1e-9)
        ->and($totals['gap_max'])->toEqualWithDelta(30.0, 1e-9)
        ->and($totals['auto_max'] + $totals['evaluator_max'] + $totals['gap_max'])->toEqualWithDelta(100.0, 1e-9);
});

it('shows the gap report pages to admins only', function () {
    import2019($this, $this->template)->assertSuccessful();
    $evaluation = Evaluation::sole();

    $this->actingAs(User::factory()->admin()->create());
    $this->get(route('reports.gap', ['kitaran' => $this->cycle->id]))->assertOk()->assertSee('Mod C');
    $this->get(route('reports.gap.detail', $evaluation))->assertOk()->assertSee('Bilangan pelajar / subjek');

    $this->actingAs($this->lecturer)->get(route('reports.gap'))->assertForbidden();
});
