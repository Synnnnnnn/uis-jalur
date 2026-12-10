<?php

use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Database\Seeders\ComponentSeeder;

/*
| EvaluationScorer reads the database and feeds the engine. The engine's arithmetic is covered
| by tests/Unit/ScoringEngineTest.php; these tests cover which decisions get used.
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

    $this->pp1 = User::factory()->create();
    $this->pp2 = User::factory()->create();

    $this->evaluation = Evaluation::create([
        'cycle_id' => $this->cycle->id,
        'user_id' => User::factory()->create(['grade' => Grade::DK45])->id,
        'pp1_id' => $this->pp1->id,
        'pp2_id' => $this->pp2->id,
        'grade' => Grade::DK45,
        'jalur' => Jalur::J1,
        'teaching_target' => 30,
        'status' => EvaluationStatus::Submitted,
    ]);

    $this->scorer = app(EvaluationScorer::class);
});

function lnptComponent(string $code): Component
{
    return Component::where('code', $code)->firstOrFail();
}

function lnptRecord(Evaluation $evaluation, string $code, array $data = [], string $title = 'Rekod ujian'): Record
{
    return Record::create([
        'evaluation_id' => $evaluation->id,
        'component_id' => lnptComponent($code)->id,
        'title' => $title,
        'data' => $data,
    ]);
}

function lnptReview(Record $record, User $reviewer, ReviewStage $stage, ReviewStatus $status, ?int $score = null, ?string $underComponent = null): RecordReview
{
    return RecordReview::create([
        'record_id' => $record->id,
        'component_id' => $underComponent ? lnptComponent($underComponent)->id : $record->component_id,
        'reviewer_id' => $reviewer->id,
        'stage' => $stage,
        'status' => $status,
        'score' => $score,
        'note' => $status === ReviewStatus::Invalid ? 'Bukti tidak sah' : null,
    ]);
}

it('keeps PP1 and PP2 apart, and combines them 50:50 by default', function () {
    $teaching = lnptRecord($this->evaluation, 'I-A', ['hours' => 30]);
    lnptReview($teaching, $this->pp1, ReviewStage::Pp1, ReviewStatus::Valid);
    lnptReview($teaching, $this->pp2, ReviewStage::Pp2, ReviewStatus::Invalid);

    $pp1 = $this->scorer->score($this->evaluation, ReviewStage::Pp1);
    $pp2 = $this->scorer->score($this->evaluation->fresh(), ReviewStage::Pp2);
    $final = $this->scorer->final($this->evaluation->fresh());

    // 30 of 30 target hours = 100% = score 5 = full 6 marks (DK45 weight for I-A).
    expect($pp1->items['I-A']->mark)->toEqualWithDelta(6.0, 1e-9)
        ->and($pp2->items['I-A']->mark)->toEqualWithDelta(0.0, 1e-9)
        ->and($final->items['I-A']->mark)->toEqualWithDelta(3.0, 1e-9)
        ->and($final->items['I-A']->detail)->toBe('PP1 6.00 × 50% + PP2 0.00 × 50%');
});

it('uses the cycle\'s PP1 weight for the final mark', function () {
    $this->evaluation->cycle->update(['settings' => ['pp1_weight' => 70]]);
    $teaching = lnptRecord($this->evaluation, 'I-A', ['hours' => 30]);
    lnptReview($teaching, $this->pp1, ReviewStage::Pp1, ReviewStatus::Valid);
    lnptReview($teaching, $this->pp2, ReviewStage::Pp2, ReviewStatus::Invalid);

    expect($this->scorer->final($this->evaluation->fresh())->items['I-A']->mark)->toEqualWithDelta(4.2, 1e-9);
});

it('counts only PP2\'s own decisions in the PP2 view, so PP2 must review everything', function () {
    $teaching = lnptRecord($this->evaluation, 'I-A', ['hours' => 30]);
    lnptReview($teaching, $this->pp1, ReviewStage::Pp1, ReviewStatus::Valid);

    $pp2 = $this->scorer->score($this->evaluation, ReviewStage::Pp2);
    $final = $this->scorer->final($this->evaluation->fresh());

    expect($pp2->items['I-A']->mark)->toEqualWithDelta(0.0, 1e-9)
        ->and($pp2->incomplete)->toContain('I-A / Rekod ujian')
        ->and($final->incomplete)->toContain('PP2: I-A / Rekod ujian');
});

it('reviews shared records separately under each component (II-A and II-B)', function () {
    $student = lnptRecord($this->evaluation, 'II-A', ['level' => 'Projek Tahun Akhir', 'role' => 'Utama']);
    lnptReview($student, $this->pp1, ReviewStage::Pp1, ReviewStatus::Valid);
    lnptReview($student, $this->pp1, ReviewStage::Pp1, ReviewStatus::Valid, score: 4, underComponent: 'II-B');

    $result = $this->scorer->score($this->evaluation, ReviewStage::Pp1);

    // II-A: 1 UBP of DK45 target 4 = 1/4 × 5 = 1.25.  II-B: score 4/5 × 3 = 2.4.
    expect($result->items['II-A']->mark)->toEqualWithDelta(1.25, 1e-9)
        ->and($result->items['II-B']->mark)->toEqualWithDelta(2.4, 1e-9);
});

it('lists every I-C criterion for review even before the PYD adds anything', function () {
    $input = $this->scorer->input($this->evaluation);
    $ic = collect($input->components)->firstWhere('code', 'I-C');

    expect($ic->rows)->toHaveCount(4)
        ->and($ic->rows[0]->title)->toBe('OBE dilaksanakan')
        ->and($this->scorer->score($this->evaluation, ReviewStage::Pp1)->incomplete)->toContain('I-C / semua kriteria mesti dinilai');
});

it('includes TERAS, bonus and only the chosen jalur', function () {
    $codes = collect($this->scorer->input($this->evaluation)->components)->pluck('code')->all();

    expect($codes)->toContain('I-A', 'V-C', 'J1-A', 'B-I')
        ->not->toContain('J2-A1', 'J3-A', 'J4-A');
});

it('counts approved bonus only when the cycle enables bonus, capped at the maximum', function () {
    ComponentReview::create([
        'evaluation_id' => $this->evaluation->id,
        'component_id' => lnptComponent('B-I')->id,
        'reviewer_id' => $this->pp2->id,
        'stage' => ReviewStage::Admin,
        'overall_score' => 5,
    ]);

    expect($this->scorer->approvedBonus($this->evaluation))->toBe(0.0);

    $this->cycle->update(['settings' => ['bonus_enabled' => true]]);

    expect($this->scorer->approvedBonus($this->evaluation->fresh()))->toEqualWithDelta(3.6, 1e-9);
});
