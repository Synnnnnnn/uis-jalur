<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Enums\ScoringMethod;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Database\Seeders\ComponentSeeder;
use Livewire\Livewire;

/*
| PP1 / PP2 review: the list, deciding every record, submitting, and the rules from the
| prototype (PP2 after PP1, stage windows, drafts private, reasons for rejections).
*/

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->cycle = Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Open,
    ]);

    $this->pp1 = User::factory()->create(['name' => 'Ketua Jabatan Ujian', 'grade' => null]);
    $this->pp2 = User::factory()->create(['name' => 'Dekan Ujian', 'grade' => null]);
    $this->pyd = User::factory()->create(['name' => 'Pensyarah Ujian', 'grade' => Grade::DK45]);

    $this->evaluation = app(OpenEvaluation::class)->open($this->cycle, $this->pyd, $this->pp1, $this->pp2);
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 30, 'status' => EvaluationStatus::Submitted]);

    foreach ([['I-A', 'TDCS1023 FUNDAMENTALS OF PROGRAMMING', ['hours' => 30]], ['J1-A', 'Kelas berbalik', []]] as [$code, $title, $data]) {
        Record::create([
            'evaluation_id' => $this->evaluation->id,
            'component_id' => Component::where('code', $code)->value('id'),
            'title' => $title,
            'data' => $data,
            'evidence' => 'Bukti ujian',
        ]);
    }
});

function reviewPage(User $user, Evaluation $evaluation)
{
    return Livewire::actingAs($user)->test('pages::review.show', ['evaluation' => $evaluation->fresh()]);
}

/** Decide every record as Sah (score 4 where needed) and confirm every empty component. */
function decideEverything($page, Evaluation $evaluation): void
{
    $components = Component::query()->applicableTo($evaluation)->where('group_code', '!=', 'B')->get();

    foreach ($components as $component) {
        $sourceId = $component->shares_records_of
            ? $components->firstWhere('code', $component->shares_records_of)->id
            : $component->id;
        $records = Record::where('evaluation_id', $evaluation->id)->where('component_id', $sourceId)->get();

        if ($records->isEmpty()) {
            $page->set("componentDecisions.{$component->id}.empty", true);

            continue;
        }

        foreach ($records as $record) {
            $component->method === ScoringMethod::Average
                ? $page->set("decisions.{$record->id}.{$component->id}.score", '4')
                : $page->set("decisions.{$record->id}.{$component->id}.status", 'valid');
        }
    }
}

it('lists submitted PYD for the evaluator and keeps drafts out of the list', function () {
    $drafting = User::factory()->create(['name' => 'Masih Draf', 'grade' => Grade::DK45]);
    app(OpenEvaluation::class)->open($this->cycle, $drafting, $this->pp1, $this->pp2);

    Livewire::actingAs($this->pp1)->test('pages::review.index')
        ->assertSee('Pensyarah Ujian')
        ->assertDontSee('Masih Draf')
        ->assertSee('1 PYD masih mengisi LNPT')
        ->assertSee('Nilai');

    // PP2: the same PYD, waiting for PP1.
    Livewire::actingAs($this->pp2)->test('pages::review.index')
        ->assertSee('Pensyarah Ujian')
        ->assertSee('Menunggu PP1');
});

it('lets PP1 submit only once every record is decided, then locks PP1', function () {
    $page = reviewPage($this->pp1, $this->evaluation);

    $page->call('submit')->assertHasErrors('submit');
    expect($this->evaluation->fresh()->status)->toBe(EvaluationStatus::Submitted);

    decideEverything($page, $this->evaluation);
    $page->call('submit')->assertHasNoErrors();

    $evaluation = $this->evaluation->fresh();
    expect($evaluation->status)->toBe(EvaluationStatus::Pp1Done)
        ->and($evaluation->pp1_submitted_at)->not->toBeNull()
        ->and(RecordReview::where('stage', ReviewStage::Pp1)->count())->toBeGreaterThan(9);

    // PP1's part is now locked.
    $record = Record::where('evaluation_id', $evaluation->id)->whereNull('criterion_key')->first();
    reviewPage($this->pp1, $evaluation)
        ->set("decisions.{$record->id}.{$record->component_id}.status", 'invalid')
        ->assertForbidden();
});

it('needs a reason before a rejection counts as decided', function () {
    $record = Record::where('evaluation_id', $this->evaluation->id)->where('title', 'Kelas berbalik')->sole();
    $key = "decisions.{$record->id}.{$record->component_id}";

    $page = reviewPage($this->pp1, $this->evaluation)->set("{$key}.status", 'invalid');
    $result = app(EvaluationScorer::class)->score($this->evaluation->fresh(), ReviewStage::Pp1);
    expect($result->incomplete)->toContain('J1-A / sebab penolakan');

    $page->set("{$key}.note", 'Tiada bukti pelaksanaan.');
    $result = app(EvaluationScorer::class)->score($this->evaluation->fresh(), ReviewStage::Pp1);
    expect($result->incomplete)->not->toContain('J1-A / sebab penolakan');
});

it('makes PP2 wait for PP1, then shows PP1\'s decisions and combines both', function () {
    $record = Record::where('evaluation_id', $this->evaluation->id)->where('title', 'Kelas berbalik')->sole();

    // Before PP1 submits, PP2 can look but not decide.
    reviewPage($this->pp2, $this->evaluation)
        ->assertSee('Menunggu PP1 menghantar penilaian')
        ->set("decisions.{$record->id}.{$record->component_id}.score", '5')
        ->assertForbidden();

    $pp1 = reviewPage($this->pp1, $this->evaluation);
    decideEverything($pp1, $this->evaluation);
    $pp1->call('submit')->assertHasNoErrors();

    $pp2 = reviewPage($this->pp2, $this->evaluation)->call('goTo', 'J1-A')->assertSee('Keputusan PP1');
    decideEverything($pp2, $this->evaluation);
    $pp2->set("decisions.{$record->id}.{$record->component_id}.score", '2');   // PP2 disagrees
    $pp2->call('submit')->assertHasNoErrors();

    $evaluation = $this->evaluation->fresh();
    $scorer = app(EvaluationScorer::class);

    // J1-A has one record: PP1 4/5, PP2 2/5, weight 20 -> 16 and 8 -> final 12 at 50:50.
    expect($evaluation->status)->toBe(EvaluationStatus::Pp2Done)
        ->and($scorer->score($evaluation, ReviewStage::Pp1)->items['J1-A']->mark)->toEqualWithDelta(16.0, 1e-9)
        ->and($scorer->score($evaluation, ReviewStage::Pp2)->items['J1-A']->mark)->toEqualWithDelta(8.0, 1e-9)
        ->and($scorer->final($evaluation)->items['J1-A']->mark)->toEqualWithDelta(12.0, 1e-9);
});

it('blocks decisions once the stage\'s period has closed', function () {
    $this->cycle->update(['pp1_closes_at' => now()->subDay()]);
    $record = Record::where('evaluation_id', $this->evaluation->id)->whereNull('criterion_key')->first();

    reviewPage($this->pp1, $this->evaluation)
        ->assertSee('Tempoh penilaian PP1 tidak dibuka')
        ->set("decisions.{$record->id}.{$record->component_id}.status", 'valid')
        ->assertForbidden();
});

it('keeps a draft private from its evaluators', function () {
    $this->evaluation->update(['status' => EvaluationStatus::Draft]);

    $this->actingAs($this->pp1)->get(route('review.show', $this->evaluation))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('review.show', $this->evaluation))->assertForbidden();
});

it('takes "LNPT saya" to the user\'s own LNPT, or home if they have none', function () {
    $this->actingAs($this->pyd)->get(route('lnpt.mine'))->assertRedirect(route('lnpt.fill', $this->evaluation));
    $this->actingAs($this->pp1)->get(route('lnpt.mine'))->assertOk()->assertSee('LNPT anda belum dibuka');
});

it('shows the evaluator\'s tasks and the stage periods on the dashboard', function () {
    // PP1: the submitted PYD is waiting for them.
    Livewire::actingAs($this->pp1)->test('pages::dashboard')
        ->assertSee('Perlu tindakan anda')
        ->assertSee('Pensyarah Ujian')
        ->assertSee('PP1 menilai');

    // PP2 before PP1 has submitted: nothing to do yet, so no row (the full list is on Penilaian PYD).
    Livewire::actingAs($this->pp2)->test('pages::dashboard')
        ->assertSee('Tiada penilaian menunggu tindakan anda')
        ->assertDontSee('Pensyarah Ujian')
        ->assertSee('Lihat semua (1)');

    // A lecturer who evaluates nobody gets no task table.
    $this->actingAs($this->pyd)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Lihat LNPT saya')   // already submitted in this setup
        ->assertSee('Bukan penilai')
        ->assertDontSee('Lihat semua');
});

it('filters, counts and sorts the review list', function () {
    $second = User::factory()->create(['name' => 'Aminah Kedua', 'grade' => Grade::DK54]);
    app(OpenEvaluation::class)->open($this->cycle, $second, $this->pp1, $this->pp2)
        ->update(['jalur' => Jalur::J2, 'teaching_target' => 24, 'status' => EvaluationStatus::Submitted]);

    $page = Livewire::actingAs($this->pp1)->test('pages::review.index');

    expect($page->instance()->rows->pluck('evaluation.pyd.name')->all())->toBe(['Aminah Kedua', 'Pensyarah Ujian']);

    $page->set('jalur', 'J2');
    expect($page->instance()->rows->pluck('evaluation.pyd.name')->all())->toBe(['Aminah Kedua'])
        ->and($page->instance()->tabs['action'][1])->toBe(1);

    $page->call('clearFilters')->call('sort', 'name')->call('sort', 'name');   // name, then descending
    expect($page->instance()->rows->pluck('evaluation.pyd.name')->all())->toBe(['Pensyarah Ujian', 'Aminah Kedua']);
});
