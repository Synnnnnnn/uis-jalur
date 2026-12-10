<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Actions\Evaluations\PublishEvaluation;
use App\Actions\Evaluations\ReopenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use App\Filament\Resources\Evaluations\Pages\ListEvaluations;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Database\Seeders\ComponentSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\ReviewFixtures;

/*
| HR publishes (and reopens), as in the prototype. PP1 scores every judged record 4/5 and
| PP2 2/5, so the two totals differ and the 50:50 combination is visible in the result.
*/

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->cycle = Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Open,
        'settings' => ['combine_confirmed' => true, 'rules_confirmed' => true],
    ]);

    $this->pp1 = User::factory()->create(['grade' => null]);
    $this->pp2 = User::factory()->create(['grade' => null]);
    $this->hr = User::factory()->hr()->create();
    $this->pyd = User::factory()->create(['grade' => Grade::DK45]);

    $this->evaluation = app(OpenEvaluation::class)->open($this->cycle, $this->pyd, $this->pp1, $this->pp2);
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 30, 'status' => EvaluationStatus::Submitted]);

    foreach ([['I-A', ['hours' => 30]], ['J1-A', []]] as [$code, $data]) {
        Record::create([
            'evaluation_id' => $this->evaluation->id,
            'component_id' => Component::where('code', $code)->value('id'),
            'title' => "Rekod {$code}",
            'data' => $data,
            'evidence' => 'Bukti',
        ]);
    }

    ReviewFixtures::complete($this->evaluation, ReviewStage::Pp1, $this->pp1, score: 4);
});

function reviewedByBoth(): Evaluation
{
    ReviewFixtures::complete(test()->evaluation, ReviewStage::Pp2, test()->pp2, score: 2);

    return test()->evaluation->fresh();
}

it('refuses to publish before PP2 has finished, or before the policies are confirmed', function () {
    $publish = fn () => app(PublishEvaluation::class)->handle($this->evaluation->fresh(), $this->hr);

    expect($publish)->toThrow(ValidationException::class);   // only PP1 so far

    reviewedByBoth();
    $this->cycle->update(['settings' => ['combine_confirmed' => true, 'rules_confirmed' => false]]);

    expect($publish)->toThrow(ValidationException::class, 'Sahkan wajaran PP1/PP2 dan dasar pemarkahan');
});

it('publishes the 50:50 mark and freezes it', function () {
    $evaluation = reviewedByBoth();
    $scorer = app(EvaluationScorer::class);
    $pp1 = $scorer->score($evaluation, ReviewStage::Pp1)->base();
    $pp2 = $scorer->score($evaluation, ReviewStage::Pp2)->base();

    $result = app(PublishEvaluation::class)->handle($evaluation, $this->hr);
    $evaluation->refresh();

    // J1-A: one record, PP1 4/5 and PP2 2/5 of 20 -> 16 and 8 -> 12 (as in ReviewTest).
    expect($pp1)->toBeGreaterThan($pp2)
        ->and($evaluation->status)->toBe(EvaluationStatus::Published)
        ->and($evaluation->published_by)->toBe($this->hr->id)
        ->and($result->breakdown['final']['items']['J1-A']['mark'])->toEqualWithDelta(12.0, 1e-9)
        ->and((float) $result->total)->toEqualWithDelta(round(($pp1 + $pp2) / 2, 2), 0.011)
        ->and((float) $result->total)->toEqualWithDelta((float) $result->teras + (float) $result->jalur, 0.011)
        ->and((float) $result->bonus)->toBe(0.0)
        ->and($result->breakdown['pp1']['base'])->toEqualWithDelta($pp1, 1e-9)
        ->and($result->breakdown['pp2']['base'])->toEqualWithDelta($pp2, 1e-9);

    // Changing the cycle's weighting later changes the live calculation, not the published result.
    $frozen = (float) $result->total;
    $this->cycle->update(['settings' => [...$this->cycle->settings, 'pp1_weight' => 100]]);

    expect($scorer->final($evaluation->fresh())->base())->toEqualWithDelta($pp1, 1e-9)
        ->and((float) $evaluation->result->fresh()->total)->toBe($frozen);
});

it('approves bonus only with evidence and a justification, within the limit', function () {
    $this->cycle->update(['settings' => [...$this->cycle->settings, 'bonus_enabled' => true]]);
    $award = Record::create([
        'evaluation_id' => $this->evaluation->id,
        'component_id' => Component::where('code', 'B-I')->value('id'),
        'title' => 'Anugerah Pensyarah Harapan',
        'evidence' => 'Sijil anugerah',
    ]);
    foreach ([[ReviewStage::Pp1, $this->pp1], [ReviewStage::Pp2, $this->pp2]] as [$stage, $reviewer]) {
        RecordReview::create(['record_id' => $award->id, 'component_id' => $award->component_id, 'reviewer_id' => $reviewer->id, 'stage' => $stage, 'status' => ReviewStatus::Valid]);
    }
    $evaluation = reviewedByBoth();
    $publish = fn (array $bonus, string $reason) => fn () => app(PublishEvaluation::class)->handle($evaluation->fresh(), $this->hr, $bonus, $reason);

    expect($publish(['B-I' => 2], ''))->toThrow(ValidationException::class, 'justifikasi')
        ->and($publish(['B-I' => 9], 'Anugerah fakulti'))->toThrow(ValidationException::class, 'melebihi had')
        ->and($publish(['B-II' => 1], 'Anugerah fakulti'))->toThrow(ValidationException::class, 'rekod pencapaian');

    $base = app(EvaluationScorer::class)->final($evaluation->fresh())->base();
    $result = app(PublishEvaluation::class)->handle($evaluation->fresh(), $this->hr, ['B-I' => 2], 'Anugerah fakulti');

    expect((float) $result->bonus)->toBe(2.0)
        ->and((float) $result->total)->toEqualWithDelta(round($base + 2, 2), 0.011)
        ->and(ComponentReview::where('stage', ReviewStage::Admin)->sole()->note)->toBe('Anugerah fakulti');

    // The final mark never goes past the cap (100 in config): bonus only fills the gap.
    // Simulated with a cap 1 mark above this PYD's base, so the 2-mark bonus is cut to 1.
    config(['lnpt.final_mark_cap' => round($base, 2) + 1]);
    app(\App\Actions\Evaluations\ReopenEvaluation::class)->handle($evaluation->fresh(), 'pp2', 'Semak had');
    ReviewFixtures::complete($evaluation->fresh(), ReviewStage::Pp2, $this->pp2, score: 2);
    $capped = app(PublishEvaluation::class)->handle($evaluation->fresh(), $this->hr, ['B-I' => 2], 'Anugerah fakulti');

    expect((float) $capped->bonus)->toBe(2.0)                                       // approved as given
        ->and((float) $capped->total)->toEqualWithDelta(round($base, 2) + 1, 0.011)  // but capped
        ->and($capped->breakdown['uncapped_total'])->toEqualWithDelta($base + 2, 0.011);
});

it('reopens a stage and undoes everything after it', function () {
    $evaluation = reviewedByBoth();
    app(PublishEvaluation::class)->handle($evaluation, $this->hr);
    $reviews = fn (ReviewStage $stage) => RecordReview::where('stage', $stage)->count();
    $pp1Reviews = $reviews(ReviewStage::Pp1);

    // PP2: back to "Menunggu PP2", result withdrawn, both evaluations kept.
    app(ReopenEvaluation::class)->handle($evaluation->fresh(), 'pp2', 'PP2 minta semak semula');
    $evaluation->refresh();
    expect($evaluation->status)->toBe(EvaluationStatus::Pp1Done)
        ->and($evaluation->result)->toBeNull()
        ->and($evaluation->published_at)->toBeNull()
        ->and($reviews(ReviewStage::Pp2))->toBeGreaterThan(0);

    // PP1: PP2's evaluation is removed, PP1's kept.
    app(ReopenEvaluation::class)->handle($evaluation, 'pp1', 'PP1 tersilap skor');
    expect($evaluation->fresh()->status)->toBe(EvaluationStatus::Submitted)
        ->and($reviews(ReviewStage::Pp2))->toBe(0)
        ->and($reviews(ReviewStage::Pp1))->toBe($pp1Reviews);

    // A stage that is not reachable from the current status is refused.
    expect(fn () => app(ReopenEvaluation::class)->handle($evaluation->fresh(), 'pp2', 'x'))->toThrow(ValidationException::class);

    // PYD: back to draft, nothing left of either evaluation.
    app(ReopenEvaluation::class)->handle($evaluation->fresh(), 'pyd', 'PYD perlu tambah bukti');
    expect($evaluation->fresh()->status)->toBe(EvaluationStatus::Draft)
        ->and(RecordReview::count())->toBe(0)
        ->and(ComponentReview::count())->toBe(0);
});

it('publishes and reopens from the Filament evaluations list', function () {
    $evaluation = reviewedByBoth();
    $this->actingAs($this->hr);

    Livewire::test(ListEvaluations::class)
        ->callAction(TestAction::make('publish')->table($evaluation))
        ->assertHasNoActionErrors();

    expect($evaluation->fresh()->status)->toBe(EvaluationStatus::Published);

    Livewire::test(ListEvaluations::class)
        ->callAction(TestAction::make('reopen')->table($evaluation->fresh()), data: ['stage' => 'pp2', 'reason' => 'Semakan semula'])
        ->assertHasNoActionErrors();

    expect($evaluation->fresh()->status)->toBe(EvaluationStatus::Pp1Done);
});

it('disables publishing until the cycle\'s policies are confirmed', function () {
    $evaluation = reviewedByBoth();
    $this->cycle->update(['settings' => []]);
    $this->actingAs($this->hr);

    Livewire::test(ListEvaluations::class)->assertActionDisabled(TestAction::make('publish')->table($evaluation));
});

it('publishes many at once, skipping those that are not ready', function () {
    $ready = reviewedByBoth();
    $notReady = app(OpenEvaluation::class)->open($this->cycle, User::factory()->create(['grade' => Grade::DK45]), $this->pp1, $this->pp2);
    $this->actingAs($this->hr);

    Livewire::test(ListEvaluations::class)
        ->selectTableRecords([$ready->id, $notReady->id])
        ->callAction(TestAction::make('publishMany')->table()->bulk());

    expect($ready->fresh()->status)->toBe(EvaluationStatus::Published)
        ->and($notReady->fresh()->status)->toBe(EvaluationStatus::Draft);
});

it('shows the published mark to the lecturer', function () {
    $result = app(PublishEvaluation::class)->handle(reviewedByBoth(), $this->hr);

    $this->actingAs($this->pyd)->get(route('lnpt.fill', $this->evaluation))
        ->assertOk()
        ->assertSee('Keputusan LNPT diterbitkan')
        ->assertSee(number_format((float) $result->total, 2));
});

it('gives the lecturer a printable result slip once published, and nobody else but HR', function () {
    $evaluation = reviewedByBoth();
    $slip = route('lnpt.slip', $evaluation);

    $this->actingAs($this->pyd)->get($slip)->assertForbidden();    // not published yet

    $result = app(PublishEvaluation::class)->handle($evaluation, $this->hr);

    $this->actingAs($this->pyd)->get($slip)
        ->assertOk()
        ->assertSee('Slip Keputusan Laporan Nilaian Prestasi Tahunan')
        ->assertSee('J1-A')
        ->assertSee(number_format((float) $result->total, 2))
        ->assertSee('Cetak / Simpan PDF');

    $this->actingAs($this->hr)->get($slip)->assertOk();
    $this->actingAs($this->pp1)->get($slip)->assertForbidden();
    $this->actingAs(User::factory()->create())->get($slip)->assertForbidden();
});
