<?php

use App\Actions\Academic\ImportAcademicData;
use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\Grade;
use App\Filament\Resources\AcademicSessions\Pages\ManageAcademicSessions;
use App\Filament\Resources\Courses\Pages\ManageCourses;
use App\Models\AcademicSession;
use App\Models\Component;
use App\Models\Course;
use App\Models\Cycle;
use App\Models\Faculty;
use App\Models\Record;
use App\Models\User;
use App\Support\CsvReader;
use App\Support\RecordForm;
use Database\Seeders\ComponentSeeder;
use Livewire\Livewire;

/*
| Academic sessions and courses copied from SP3, and how the lecturer's I-A form uses them.
| Session rows below mirror the shape of SP3's academic_sessions (codes and dates are samples).
*/

beforeEach(function () {
    $this->seed(ComponentSeeder::class);
    $this->fmkk = Faculty::create(['code' => 'S4', 'name' => 'Fakulti Multimedia Kreatif & Komputeran']);
});

function csvFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'acad').'.csv';
    file_put_contents($path, $contents);

    return $path;
}

function importSessions(): array
{
    $rows = CsvReader::read(csvFile(<<<'CSV'
        session_code,academic_year,term,programme_type,start_date,end_date
        252,2025/2026,2,Diploma & Ijazah Sarjana Muda (Sepenuh Masa),2025-11-03,2026-02-20
        261,2026/2027,1,Diploma & Ijazah Sarjana Muda (Sepenuh Masa),2026-06-20,2026-11-08
        261,2026/2027,1,ASASI (Sepenuh Masa),20/06/2026,08/11/2026
        262,2026/2027,2,Diploma & Ijazah Sarjana Muda (Sepenuh Masa),2026-11-03,2027-02-06
        272,2027/2028,2,Diploma & Ijazah Sarjana Muda (Sepenuh Masa),2027-11-01,2028-02-01
        ,2026/2027,1,Tiada kod,2026-06-20,2026-11-08
        CSV), ImportAcademicData::SESSION_COLUMNS);

    return app(ImportAcademicData::class)->sessions($rows);
}

it('imports sessions once per code and programme type, and updates on a second run', function () {
    $first = importSessions();

    expect($first['created'])->toBe(5)
        ->and($first['skipped'])->toHaveCount(1)
        ->and(AcademicSession::where('code', '261')->count())->toBe(2)
        ->and(AcademicSession::where('programme_type', 'ASASI (Sepenuh Masa)')->sole()->start_date->toDateString())->toBe('2026-06-20');

    $second = importSessions();

    expect($second['created'])->toBe(0)
        ->and($second['unchanged'])->toBe(5)
        ->and(AcademicSession::count())->toBe(5);
});

it('imports courses with their faculty and saves nothing on a dry run', function () {
    $rows = CsvReader::read(csvFile(<<<'CSV'
        course_code,course_name,credit_hours,faculty_code
        TDCS1023,FUNDAMENTALS OF PROGRAMMING,3,S4
        tdcs3124,PROGRAMMING PROJECT,4,S4
        XYZ1013,KURSUS FAKULTI LAIN,3,F9
        CSV), ImportAcademicData::COURSE_COLUMNS);

    $dry = app(ImportAcademicData::class)->courses($rows, dryRun: true);
    expect($dry['created'])->toBe(3)->and(Course::count())->toBe(0);

    $result = app(ImportAcademicData::class)->courses($rows);

    expect($result['created'])->toBe(3)
        ->and($result['warnings'])->toHaveCount(1)                       // unknown faculty F9
        ->and(Course::where('code', 'TDCS3124')->sole()->faculty_id)->toBe($this->fmkk->id) // code upper-cased
        ->and(Course::where('code', 'XYZ1013')->sole()->faculty_id)->toBeNull();
});

it('offers only sessions inside the cycle, and the faculty\'s courses, on the I-A form', function () {
    importSessions();
    Course::create(['code' => 'TDCS1023', 'name' => 'FUNDAMENTALS OF PROGRAMMING', 'faculty_id' => $this->fmkk->id]);
    Course::create(['code' => 'XYZ1013', 'name' => 'KURSUS FAKULTI LAIN']);

    $cycle = Cycle::create([
        'title' => 'LNPT 2026', 'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'status' => CycleStatus::Open,
    ]);
    $pyd = User::factory()->create(['grade' => Grade::DK45, 'faculty_id' => $this->fmkk->id]);
    $evaluation = app(OpenEvaluation::class)->open($cycle, $pyd);

    $fields = collect(RecordForm::fields(Component::where('code', 'I-A')->sole(), $evaluation))->keyBy('key');

    // 252 ends Feb 2026 (overlaps), 261 and 262 fall in 2026, 272 is in 2027: left out.
    expect($fields['session']['options'])->toBe(['252', '261', '262'])
        ->and($fields['session']['labels']['261'])->toBe('261 · 2026/2027 Semester 1')
        ->and($fields['title']['suggestions'])->toBe(['TDCS1023 FUNDAMENTALS OF PROGRAMMING']);

    // Saving through the lecturer's page stores the session code and the course text.
    Livewire::actingAs($pyd)->test('pages::lnpt.fill', ['evaluation' => $evaluation])
        ->call('openRecord', Component::where('code', 'I-A')->value('id'))
        ->set('form.title', 'TDCS1023 FUNDAMENTALS OF PROGRAMMING')
        ->set('form.hours', '12')
        ->set('evidence', 'Jadual waktu')
        ->set('form.session', 'I') // the rubric's old choices are no longer valid once sessions exist
        ->call('saveRecord')
        ->assertHasErrors('form.session')
        ->set('form.session', '261')
        ->call('saveRecord')
        ->assertHasNoErrors();

    expect(Record::where('evaluation_id', $evaluation->id)->where('session', '261')->sole()->title)
        ->toBe('TDCS1023 FUNDAMENTALS OF PROGRAMMING');
});

it('falls back to the rubric\'s I / II / III when no sessions are loaded', function () {
    $cycle = Cycle::create([
        'title' => 'LNPT 2026', 'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'status' => CycleStatus::Open,
    ]);
    $evaluation = app(OpenEvaluation::class)->open($cycle, User::factory()->create(['grade' => Grade::DK45]));

    $fields = collect(RecordForm::fields(Component::where('code', 'I-A')->sole(), $evaluation))->keyBy('key');

    expect($fields['session']['options'])->toBe(['I', 'II', 'III'])
        ->and($fields['title']['suggestions'])->toBe([]);
});

it('lists sessions and courses in the admin panel', function () {
    importSessions();
    Course::create(['code' => 'TDCS1023', 'name' => 'FUNDAMENTALS OF PROGRAMMING', 'faculty_id' => $this->fmkk->id]);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageAcademicSessions::class)->assertCanSeeTableRecords(AcademicSession::all());
    Livewire::test(ManageCourses::class)->assertCanSeeTableRecords(Course::all());
});
