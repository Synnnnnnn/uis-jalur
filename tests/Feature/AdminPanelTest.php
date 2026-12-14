<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Filament\Resources\Evaluations\Pages\CreateEvaluation;
use App\Filament\Resources\Evaluations\Pages\ListEvaluations;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\AcademicSession;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Faculty;
use App\Models\Record;
use App\Models\User;
use Database\Seeders\ComponentSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Navigation\NavigationManager;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->cycle = Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Draft,
    ]);
});

it('lets active admins into the panel and keeps everyone else out', function () {
    $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();

    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();

    $this->actingAs(User::factory()->admin()->create(['is_active' => false]))->get('/admin')->assertForbidden();
});

it('opens evaluations for active academic staff only, once each, with criteria rows', function () {
    $lecturer = User::factory()->create(['grade' => Grade::DK52, 'position' => 'Pensyarah Kanan']);
    User::factory()->create(['grade' => Grade::DK45, 'is_active' => false]);
    User::factory()->create(['grade' => null]); // non-academic staff

    $opener = app(OpenEvaluation::class);

    expect($opener->forAllActiveStaff($this->cycle))->toBe(1)
        ->and($opener->forAllActiveStaff($this->cycle))->toBe(0); // second run creates nothing

    $evaluation = Evaluation::sole();

    expect($evaluation->user_id)->toBe($lecturer->id)
        ->and($evaluation->grade)->toBe(Grade::DK52)
        ->and($evaluation->position)->toBe('Pensyarah Kanan')
        // I-C has 4 fixed criteria and V-A has 5.
        ->and(Record::where('evaluation_id', $evaluation->id)->whereNotNull('criterion_key')->count())->toBe(9);
});

it('refuses an evaluation where the PYD is their own PP1', function () {
    $this->actingAs(User::factory()->admin()->create());
    $lecturer = User::factory()->create(['grade' => Grade::DK45]);

    Livewire::test(CreateEvaluation::class)
        ->fillForm([
            'cycle_id' => $this->cycle->id,
            'user_id' => $lecturer->id,
            'grade' => Grade::DK45->value,
            'pp1_id' => $lecturer->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['pp1_id']);

    expect(Evaluation::count())->toBe(0);
});

it('creates an evaluation from the form with its criteria rows', function () {
    $this->actingAs(User::factory()->admin()->create());
    $lecturer = User::factory()->create(['grade' => Grade::DK45]);
    $hod = User::factory()->create();
    $dean = User::factory()->create();

    Livewire::test(CreateEvaluation::class)
        ->fillForm([
            'cycle_id' => $this->cycle->id,
            'user_id' => $lecturer->id,
            'grade' => Grade::DK45->value,
            'pp1_id' => $hod->id,
            'pp2_id' => $dean->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $evaluation = Evaluation::sole();

    expect($evaluation->pp1_id)->toBe($hod->id)
        ->and($evaluation->pp2_id)->toBe($dean->id)
        ->and(Record::where('evaluation_id', $evaluation->id)->count())->toBe(9);
});

it('shows each lecturer\'s jalur for the newest cycle in the staff list', function () {
    $older = Cycle::create([
        'title' => 'LNPT 2025', 'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2025-01-01', 'period_end' => '2025-12-31', 'status' => CycleStatus::Closed,
    ]);

    $j2 = User::factory()->create(['grade' => Grade::DK45]);
    $undecided = User::factory()->create(['grade' => Grade::DK45]);
    $notOpened = User::factory()->create(['grade' => Grade::DK45]);

    app(OpenEvaluation::class)->open($this->cycle, $j2)->update(['jalur' => Jalur::J2]);
    app(OpenEvaluation::class)->open($this->cycle, $undecided);
    app(OpenEvaluation::class)->open($older, $notOpened)->update(['jalur' => Jalur::J1]); // older cycle: ignored

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ListStaff::class)
        ->assertTableColumnStateSet('current_jalur', 'J2', $j2)
        ->assertTableColumnStateSet('current_jalur', 'Belum pilih', $undecided)
        ->assertTableColumnStateSet('current_jalur', null, $notOpened)
        ->filterTable('current_jalur', Jalur::J2->value)
        ->assertCanSeeTableRecords([$j2])
        ->assertCanNotSeeTableRecords([$undecided, $notOpened]);
});

it('lets HR set the jalur for several drafts at once, and labels it J1–J4', function () {
    $draft = app(OpenEvaluation::class)->open($this->cycle, User::factory()->create(['grade' => Grade::DK45]));
    $submitted = app(OpenEvaluation::class)->open($this->cycle, User::factory()->create(['grade' => Grade::DK45]));
    $submitted->update(['status' => EvaluationStatus::Submitted]);

    $this->actingAs(User::factory()->hr()->create());

    $assign = fn (array $data) => Livewire::test(ListEvaluations::class)
        ->selectTableRecords([$draft->id, $submitted->id])
        ->callAction(TestAction::make('assignJalur')->table()->bulk(), data: $data);

    $assign(['jalur' => 'J1', 'teaching_target' => 40])->assertHasActionErrors(['teaching_target']); // J1 range is 30–36
    expect($draft->fresh()->jalur)->toBeNull();

    $assign(['jalur' => 'J1', 'teaching_target' => 32])->assertHasNoActionErrors();

    expect($draft->fresh()->jalur)->toBe(Jalur::J1)
        ->and((float) $draft->fresh()->teaching_target)->toBe(32.0)
        ->and($submitted->fresh()->jalur)->toBeNull()                       // already submitted: left alone
        ->and(Jalur::J3->getLabel())->toBe('J3 · Kepimpinan & Pengurusan');
});

it('keeps setup links visible and disables them until their prerequisites exist', function () {
    $this->cycle->delete();
    $this->actingAs(User::factory()->admin()->create());

    $sidebar = function (): DOMXPath {
        $this->app->forgetInstance(NavigationManager::class);
        $response = $this->get('/admin/cycles/create')->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());

        return new DOMXPath($document);
    };

    $isDisabled = function (DOMXPath $sidebar, string $label): bool {
        return $sidebar->query("//li[@aria-disabled='true']/a[@href='#']/span[normalize-space() = '{$label}']")->length === 1;
    };

    $linksTo = function (DOMXPath $sidebar, string $label, string $path): bool {
        return $sidebar->query("//li[not(@aria-disabled)]/a[@href='".url($path)."']/span[normalize-space() = '{$label}']")->length === 1;
    };

    $initial = $sidebar();
    expect($isDisabled($initial, 'Dashboard'))->toBeTrue()
        ->and($isDisabled($initial, 'Jabatan'))->toBeTrue()
        ->and($isDisabled($initial, 'Kakitangan'))->toBeTrue()
        ->and($isDisabled($initial, 'Kursus'))->toBeTrue()
        ->and($linksTo($initial, 'Fakulti', '/admin/faculties'))->toBeTrue()
        ->and($linksTo($initial, 'Sesi Akademik', '/admin/academic-sessions'))->toBeTrue();

    $this->get('/admin/staff/create')->assertForbidden();
    $faculty = Faculty::create(['code' => 'TEST', 'name' => 'Fakulti Ujian']);

    $withFaculty = $sidebar();
    expect($linksTo($withFaculty, 'Jabatan', '/admin/departments'))->toBeTrue()
        ->and($isDisabled($withFaculty, 'Kakitangan'))->toBeTrue()
        ->and($isDisabled($withFaculty, 'Kursus'))->toBeTrue();

    $faculty->departments()->create(['code' => 'TEST', 'name' => 'Jabatan Ujian']);
    AcademicSession::create([
        'code' => '261',
        'programme_type' => '',
        'start_date' => '2026-01-01',
        'end_date' => '2026-05-31',
    ]);

    $this->cycle->replicate()->save();
    $complete = $sidebar();
    expect($linksTo($complete, 'Dashboard', '/admin'))->toBeTrue()
        ->and($linksTo($complete, 'Kakitangan', '/admin/staff'))->toBeTrue()
        ->and($linksTo($complete, 'Kursus', '/admin/courses'))->toBeTrue();

    $this->get('/admin')->assertOk();
    $this->get('/admin/staff/create')->assertOk();
});

it('shows the admin panel with the user menu in the sidebar and the cycle stats', function () {
    $this->actingAs(User::factory()->hr()->create(['name' => 'Pegawai HR']))
        ->get('/admin')
        ->assertOk()
        ->assertSee('fi-sidebar', escape: false)
        ->assertSee('Statistik');
});
