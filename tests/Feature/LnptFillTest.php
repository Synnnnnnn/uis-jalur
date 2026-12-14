<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\User;
use Database\Seeders\ComponentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->cycle = Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Open, // no window dates = open on both sides
    ]);

    $this->pyd = User::factory()->create(['grade' => Grade::DK45]);
    $this->pp1 = User::factory()->create();
    $this->evaluation = app(OpenEvaluation::class)->open($this->cycle, $this->pyd, $this->pp1);
});

function lnptPage(Evaluation $evaluation)
{
    return Livewire::test('pages::lnpt.fill', ['evaluation' => $evaluation]);
}

function componentId(string $code): int
{
    return Component::where('code', $code)->value('id');
}

it('opens only for the PYD', function () {
    $this->actingAs($this->pyd)->get(route('lnpt.fill', $this->evaluation))->assertOk();
    $this->actingAs($this->pp1)->get(route('lnpt.fill', $this->evaluation))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('lnpt.fill', $this->evaluation))->assertForbidden();
});

it('shows the jalur HR set and lets the PYD choose only the J2 impact path', function () {
    $this->actingAs($this->pyd);

    // No jalur yet: the PYD is told HR sets it, and cannot set it themselves.
    lnptPage($this->evaluation)
        ->assertSee('Jalur belum ditetapkan oleh HR')
        ->assertDontSee('Simpan laluan impak')
        ->call('saveProfile')
        ->assertForbidden();

    // HR sets J2: the PYD sees it and picks the impact path.
    $this->evaluation->update(['jalur' => Jalur::J2, 'teaching_target' => 12]);

    lnptPage($this->evaluation)
        ->assertSee('J2 · Penyelidikan & Penerbitan')
        ->set('impactPath', 'C')->call('saveProfile')->assertHasErrors(['impactPath'])
        ->set('impactPath', 'B')->call('saveProfile')->assertHasNoErrors();

    expect($this->evaluation->fresh())
        ->jalur->toBe(Jalur::J2)
        ->impact_path->toBe('B');
});

it('adds a record with evidence and a file kept on the private disk', function () {
    Storage::fake('local');
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32]);
    $this->actingAs($this->pyd);

    lnptPage($this->evaluation)
        ->call('openRecord', componentId('I-A'))
        ->set('form.session', 'I')
        ->set('form.title', 'KOM101 Pengaturcaraan')
        ->set('form.hours', '14')
        ->set('evidence', 'Jadual waktu Sesi I')
        ->set('upload', UploadedFile::fake()->image('jadual.png'))
        ->call('saveRecord')
        ->assertHasNoErrors();

    $record = Record::where('component_id', componentId('I-A'))->sole();

    expect($record->title)->toBe('KOM101 Pengaturcaraan')
        ->and($record->session)->toBe('I')
        ->and($record->field('hours'))->toEqual(14.0)
        ->and($record->attachments)->toHaveCount(1);

    Storage::disk('local')->assertExists($record->attachments->first()->path);
});

it('rejects a choice that is not in the component\'s list', function () {
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32]);
    $this->actingAs($this->pyd);

    lnptPage($this->evaluation)
        ->call('openRecord', componentId('I-B'))
        ->set('form.title', 'KOM101')
        ->set('form.kind', 'Bukan pilihan sah')
        ->call('saveRecord')
        ->assertHasErrors(['form.kind']);
});

it('lists every problem on submit, then submits once they are fixed', function () {
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32]);
    $record = Record::create([
        'evaluation_id' => $this->evaluation->id,
        'component_id' => componentId('I-A'),
        'title' => 'KOM101',
        'data' => ['hours' => 14],
    ]);
    $this->actingAs($this->pyd);

    lnptPage($this->evaluation)->set('declare', true)->call('submit')->assertHasErrors(['submit']);
    expect($this->evaluation->fresh()->status)->toBe(EvaluationStatus::Draft);

    $record->update(['evidence' => 'Jadual waktu']);

    lnptPage($this->evaluation)->set('declare', true)->call('submit')->assertHasNoErrors();
    expect($this->evaluation->fresh()->status)->toBe(EvaluationStatus::Submitted);
});

it('locks the LNPT after submission', function () {
    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32, 'status' => EvaluationStatus::Submitted]);
    $this->actingAs($this->pyd);

    lnptPage($this->evaluation)->call('openRecord', componentId('I-A'))->assertForbidden();
});

it('serves evidence files only to people allowed to see the evaluation', function () {
    Storage::fake('local');
    Storage::disk('local')->put('evidence/x/bukti.pdf', 'pdf');
    $record = Record::create([
        'evaluation_id' => $this->evaluation->id,
        'component_id' => componentId('I-A'),
        'title' => 'KOM101',
    ]);
    $attachment = $record->attachments()->create([
        'disk' => 'local', 'path' => 'evidence/x/bukti.pdf', 'original_name' => 'bukti.pdf', 'size' => 3,
    ]);

    $this->actingAs($this->pyd)->get(route('attachments.download', $attachment))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('attachments.download', $attachment))->assertForbidden();

    // PP1 may see it only after the PYD submits.
    $this->actingAs($this->pp1)->get(route('attachments.download', $attachment))->assertForbidden();
    $this->evaluation->update(['status' => EvaluationStatus::Submitted]);
    $this->actingAs($this->pp1)->get(route('attachments.download', $attachment))->assertOk();
});

it('shows one section at a time and moves between them', function () {
    $this->actingAs($this->pyd);

    // Before HR sets the jalur, TERAS can be filled but no jalur component is offered.
    lnptPage($this->evaluation)
        ->call('goTo', 'I-A')->assertSet('section', 'I-A')
        ->call('goTo', 'J1-A')->assertSet('section', 'profil')
        ->assertSee('Komponen jalur dipaparkan selepas HR menetapkan jalur anda');

    $this->evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 32]);

    lnptPage($this->evaluation)
        ->call('step', 1)
        ->assertSet('section', 'I-A')
        ->assertSee('Jam Pengajaran')
        ->call('goTo', 'III-A')
        ->assertSet('section', 'III-A')
        ->assertSee('Rekod pencapaian')
        ->call('goTo', 'J2-A1')            // another jalur's component: not offered
        ->assertSet('section', 'profil')
        ->call('step', -1)                 // already at the start
        ->assertSet('section', 'profil');

    // The open section comes from the URL, so a refresh keeps the lecturer's place.
    Livewire::withQueryParams(['bahagian' => 'hantar'])
        ->test('pages::lnpt.fill', ['evaluation' => $this->evaluation])
        ->assertSee('Semakan sebelum dihantar')
        ->assertSee('Hantar LNPT');
});

it('has no public registration', function () {
    $this->get('/register')->assertRedirect(route('home'));
});

it('sends guests who open the admin panel to the single login page', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});
