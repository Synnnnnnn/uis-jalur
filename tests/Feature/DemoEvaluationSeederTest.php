<?php

use App\Actions\Evaluations\SubmitEvaluation;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\Position;
use App\Enums\RecordSource;
use App\Enums\ReviewStage;
use App\Models\AcademicSession;
use App\Models\Component;
use App\Models\Course;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\Evaluation;
use App\Models\Faculty;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Database\Seeders\ComponentSeeder;
use Database\Seeders\DemoEvaluationSeeder;
use Illuminate\Support\Facades\Hash;

/*
| A faculty shaped like the real FMKK data: a Ketua Jabatan and a Ketua Program (both PYD),
| a Dekan (empty LNPT, fills it by hand), a TNC (evaluator only), seven DK45 and two DK54 lecturers.
| Expected marks were worked out by running database/data/demo_evaluations.php through the
| scoring engine outside Laravel. If you change the demo data, update these numbers.
*/

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->faculty = Faculty::create(['code' => 'S4', 'name' => 'FMKK']);
    $department = Department::create(['faculty_id' => $this->faculty->id, 'code' => 'JK', 'name' => 'Jabatan Komputeran']);
    $place = ['faculty_id' => $this->faculty->id, 'department_id' => $department->id];
    $staff = fn (string $position, ?Grade $grade, array $extra = []) => User::factory()->create([...$place, 'position' => $position, 'grade' => $grade, ...$extra]);

    $this->hod = $staff('Ketua Jabatan', Grade::DK45);
    $this->programHead = $staff('Ketua Program', Grade::DK54);
    $this->dean = $staff('Dekan', Grade::DK54);
    $this->tnc = $staff('Timbalan Naib Canselor', null, ['faculty_id' => null, 'department_id' => null]);

    $this->dk45 = collect(range(1, 7))->map(fn () => $staff('Pensyarah', Grade::DK45));
    $this->dk54 = collect(range(1, 2))->map(fn () => $staff('Pensyarah', Grade::DK54));
});

function demoEvaluation(User $lecturer): Evaluation
{
    return Evaluation::whereBelongsTo(Cycle::where('title', DemoEvaluationSeeder::CYCLE_TITLE)->sole())
        ->where('user_id', $lecturer->id)
        ->sole();
}

it('gives every graded lecturer one profile, and the Dekan an empty LNPT', function () {
    $this->seed(DemoEvaluationSeeder::class);

    expect(Evaluation::count())->toBe(12)
        ->and($this->tnc->evaluations()->count())->toBe(0)
        ->and(Evaluation::pluck('status')->countBy(fn ($s) => $s->value)->all())
        ->toEqual(['pp2_done' => 4, 'pp1_done' => 3, 'submitted' => 2, 'draft' => 3]);

    // The Dekan's own LNPT: open, nothing filled in, evaluated by the TNC (no NC in this faculty).
    $dean = demoEvaluation($this->dean);
    expect($dean->status)->toBe(EvaluationStatus::Draft)
        ->and($dean->records()->whereNull('criterion_key')->count())->toBe(0)
        ->and($dean->pp1_id)->toBe($this->tnc->id)
        ->and($dean->pp2_id)->toBeNull()
        ->and(Hash::check('password', $this->tnc->fresh()->password))->toBeTrue();

    // Profiles go by position first, then grade.
    $hod = demoEvaluation($this->hod);
    expect($hod->jalur)->toBe(Jalur::J3)
        ->and($hod->status)->toBe(EvaluationStatus::Pp2Done)
        ->and($hod->pp1_id)->toBe($this->dean->id)     // Ketua Jabatan: Dekan, then TNC
        ->and($hod->pp2_id)->toBe($this->tnc->id)
        ->and(demoEvaluation($this->programHead)->status)->toBe(EvaluationStatus::Pp1Done)
        ->and(demoEvaluation($this->dk54[0])->jalur)->toBe(Jalur::J2)   // senior researcher
        ->and(demoEvaluation($this->dk54[1])->jalur)->toBe(Jalur::J1);  // teaching expert

    $kuat = demoEvaluation($this->dk45[0]);
    expect($kuat->status)->toBe(EvaluationStatus::Pp2Done)
        ->and($kuat->pp1_id)->toBe($this->hod->id)      // lecturer: Ketua Jabatan, then Dekan
        ->and($kuat->pp2_id)->toBe($this->dean->id)
        ->and($kuat->records()->where('source', RecordSource::Rms)->count())->toBe(9)
        ->and(Hash::check('password', $this->dk45[0]->fresh()->password))->toBeTrue()
        ->and(Hash::check('password', $this->hod->fresh()->password))->toBeTrue();

    $baru = demoEvaluation($this->dk45[2]);
    expect($baru->status)->toBe(EvaluationStatus::Draft)
        ->and(RecordReview::whereIn('record_id', $baru->records()->pluck('id'))->count())->toBe(0);
});

it('produces the expected marks from PP1 and PP2 reviews', function () {
    $this->seed(DemoEvaluationSeeder::class);
    $scorer = app(EvaluationScorer::class);

    // PP1 and PP2 each evaluate in full; the final mark is 50:50 (the cycle default).
    $kuatPp1 = $scorer->score(demoEvaluation($this->dk45[0]), ReviewStage::Pp1);
    $kuatPp2 = $scorer->score(demoEvaluation($this->dk45[0]), ReviewStage::Pp2);
    $kuat = $scorer->final(demoEvaluation($this->dk45[0]));

    expect($kuatPp1->isComplete() && $kuatPp2->isComplete() && $kuat->isComplete())->toBeTrue()
        ->and($kuatPp1->items['V-B']->mark)->toEqualWithDelta(3.2, 1e-9)    // PP1 scored 4
        ->and($kuatPp2->items['V-B']->mark)->toEqualWithDelta(4.0, 1e-9)    // PP2 scored 5
        ->and($kuat->items['V-B']->mark)->toEqualWithDelta(3.6, 1e-9)       // half of each
        ->and($kuatPp1->base())->toEqualWithDelta(89.3317, 1e-4)
        ->and($kuatPp2->base())->toEqualWithDelta(89.8317, 1e-4)
        ->and($kuat->base())->toEqualWithDelta(89.5817, 1e-4);

    $sederhana = $scorer->score(demoEvaluation($this->dk45[1]), ReviewStage::Pp1);
    expect($sederhana->base())->toEqualWithDelta(58.1867, 1e-4)
        ->and($sederhana->items['III-B']->acceptedCount)->toBe(1)          // one output rejected
        ->and($sederhana->items['III-C']->mark)->toEqualWithDelta(0.0, 1e-9); // MyJurnal counts only at DK41

    // Both done: the final 50:50 mark. Waiting for PP2: PP1's own marks.
    $expected = [
        [$this->hod, 'final', 79.4600],
        [$this->programHead, 'pp1', 76.3717],
        [$this->dk54[1], 'final', 86.8650],
        [$this->dk45[4], 'final', 66.4700],
        [$this->dk45[5], 'pp1', 57.8250],
    ];

    foreach ($expected as [$lecturer, $view, $total]) {
        $evaluation = demoEvaluation($lecturer);
        $result = $view === 'final' ? $scorer->final($evaluation) : $scorer->score($evaluation, ReviewStage::Pp1);
        expect($result->isComplete())->toBeTrue()
            ->and($result->base())->toEqualWithDelta($total, 1e-4);
    }
});

it('only uses data that passes the submission checks, double counting included', function () {
    $this->seed(DemoEvaluationSeeder::class);
    $checker = app(SubmitEvaluation::class);

    Evaluation::where('status', '!=', EvaluationStatus::Draft)->get()
        ->each(fn (Evaluation $evaluation) => expect($checker->problems($evaluation))->toBe([]));
});

it('uses the imported course list and session codes when they exist', function () {
    Course::create(['code' => 'TDCS3103', 'name' => 'WEB PROGRAMMING', 'faculty_id' => $this->faculty->id]);
    AcademicSession::create(['code' => '261', 'academic_year' => '2026/2027', 'term' => 1, 'programme_type' => 'Diploma', 'start_date' => '2026-06-20', 'end_date' => '2026-11-08']);
    AcademicSession::create(['code' => '262', 'academic_year' => '2026/2027', 'term' => 2, 'programme_type' => 'Diploma', 'start_date' => '2026-11-03', 'end_date' => '2027-02-06']);

    $this->seed(DemoEvaluationSeeder::class);

    $teaching = demoEvaluation($this->dk45[0])->records()
        ->where('component_id', Component::where('code', 'I-A')->value('id'))
        ->orderBy('id')->get();

    expect($teaching->pluck('title')->unique()->all())->toBe(['TDCS3103 WEB PROGRAMMING'])
        ->and($teaching->pluck('session')->all())->toBe(['261', '262']);
});

it('matches profiles by position, then grade, and reuses general ones when needed', function () {
    $profiles = [
        'head' => ['position' => 'Ketua Jabatan'],
        'program' => ['position' => 'Ketua Program'],
        'a' => ['grade' => 'DK45'],
        'b' => ['grade' => 'DK54'],
    ];

    $users = collect([
        new User(['position' => 'Pensyarah', 'grade' => Grade::DK45]),
        new User(['position' => 'Ketua Jabatan', 'grade' => Grade::DK45]),
        new User(['position' => 'Pensyarah', 'grade' => Grade::DK45]),
    ])->each(function (User $user, int $i) {
        $user->id = $i + 1;
    });

    $keys = collect(DemoEvaluationSeeder::assign($profiles, $users))->mapWithKeys(fn ($a) => [$a['user']->id => $a['key']]);

    // Nobody is Ketua Program, so that profile is not used; "b" (DK54) finds no DK54 lecturer
    // and goes to the next free lecturer instead.
    expect($keys->all())->toBe([1 => 'a', 2 => 'head', 3 => 'b']);
});

it('removes the placeholder evaluators from earlier versions', function () {
    $placeholders = collect(DemoEvaluationSeeder::OLD_PLACEHOLDERS)->map(fn (string $staffNo) => User::factory()->create([
        'staff_no' => $staffNo, 'email' => "p{$staffNo}@example.test", 'grade' => null,
    ]));

    $this->seed(DemoEvaluationSeeder::class);

    expect(User::whereIn('id', $placeholders->pluck('id'))->count())->toBe(0);
});

it('changes nothing when the department has no Ketua Jabatan yet', function () {
    $this->hod->update(['position' => Position::Pensyarah->value]);

    $this->seed(DemoEvaluationSeeder::class);

    expect(Evaluation::count())->toBe(0);
});

it('starts clean when run again', function () {
    $this->seed(DemoEvaluationSeeder::class);
    $records = Record::count();
    $reviews = RecordReview::count();

    $this->seed(DemoEvaluationSeeder::class);

    expect(Evaluation::count())->toBe(12)
        ->and(Record::count())->toBe($records)
        ->and(RecordReview::count())->toBe($reviews)
        ->and(Cycle::where('title', DemoEvaluationSeeder::CYCLE_TITLE)->count())->toBe(1);
});
