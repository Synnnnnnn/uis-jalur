<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\Grade;
use App\Enums\Position;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\EvaluatorChain;

/*
| lecturer -> Ketua Jabatan + Dekan; Ketua Jabatan -> Dekan + TNC; Dekan -> TNC + NC.
*/

beforeEach(function () {
    $faculty = Faculty::create(['code' => 'S4', 'name' => 'FMKK']);
    $other = Faculty::create(['code' => 'S9', 'name' => 'Fakulti lain']);
    $computing = Department::create(['faculty_id' => $faculty->id, 'code' => 'JK', 'name' => 'Komputeran']);
    $media = Department::create(['faculty_id' => $faculty->id, 'code' => 'JM', 'name' => 'Multimedia']);

    $at = fn (Faculty $f, ?Department $d = null) => ['faculty_id' => $f->id, 'department_id' => $d?->id];
    $as = fn (Position $p) => ['position' => $p->value];

    $this->lecturer = User::factory()->create([...$at($faculty, $computing), ...$as(Position::Pensyarah)]);
    $this->hod = User::factory()->create([...$at($faculty, $computing), ...$as(Position::KetuaJabatan)]);
    $this->otherHod = User::factory()->create([...$at($faculty, $media), ...$as(Position::KetuaJabatan)]);
    $this->dean = User::factory()->create([...$at($faculty), ...$as(Position::Dekan)]);
    $this->otherDean = User::factory()->create([...$at($other), ...$as(Position::Dekan)]);
    $this->tnc = User::factory()->create($as(Position::TimbalanNaibCanselor));
    $this->nc = User::factory()->create($as(Position::NaibCanselor));
});

it('gives a lecturer their own department head and faculty dean', function () {
    $chain = EvaluatorChain::for($this->lecturer);

    expect($chain['pp1']->is($this->hod))->toBeTrue()          // not the other department's head
        ->and($chain['pp2']->is($this->dean))->toBeTrue();     // not the other faculty's dean
});

it('moves one level up for a Ketua Jabatan and a Dekan', function () {
    expect(EvaluatorChain::for($this->hod)['pp1']->is($this->dean))->toBeTrue()
        ->and(EvaluatorChain::for($this->hod)['pp2']->is($this->tnc))->toBeTrue()
        ->and(EvaluatorChain::for($this->dean)['pp1']->is($this->tnc))->toBeTrue()
        ->and(EvaluatorChain::for($this->dean)['pp2']->is($this->nc))->toBeTrue();
});

it('leaves a gap instead of guessing when nobody holds the post', function () {
    $this->hod->update(['is_active' => false]);

    expect(EvaluatorChain::for($this->lecturer)['pp1'])->toBeNull()
        ->and(EvaluatorChain::for($this->lecturer)['pp2']->is($this->dean))->toBeTrue();
});

it('fills PP1 and PP2 from positions when an LNPT is opened, without replacing HR\'s choice', function () {
    $cycle = Cycle::create([
        'title' => 'LNPT 2026', 'scheme' => 'teras_jalur_2026',
        'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
        'status' => CycleStatus::Open,
    ]);
    $this->dean->update(['grade' => Grade::DK54]);
    $opener = app(OpenEvaluation::class);

    // The dean's own LNPT: TNC then NC.
    $mine = $opener->open($cycle, $this->dean);
    expect($mine->pp1_id)->toBe($this->tnc->id)->and($mine->pp2_id)->toBe($this->nc->id);

    // An LNPT opened before this change, with a gap and one evaluator HR chose by hand.
    $mine->update(['pp1_id' => $this->otherDean->id, 'pp2_id' => null]);
    expect($opener->fillMissingEvaluators($cycle))->toBe(1);

    $mine->refresh();
    expect($mine->pp1_id)->toBe($this->otherDean->id)          // kept
        ->and($mine->pp2_id)->toBe($this->nc->id)              // filled
        ->and($opener->fillMissingEvaluators($cycle))->toBe(0);
});
