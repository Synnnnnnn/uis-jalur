<?php

use App\Actions\Setup\SetupWorkbook;
use App\Enums\CycleStatus;
use App\Enums\Role;
use App\Filament\Resources\Cycles\Pages\CreateCycle;
use App\Filament\Resources\Faculties\Pages\ManageFaculties;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

function writeSetupWorkbook(array $sheets): string
{
    $path = tempnam(sys_get_temp_dir(), 'uis-xlsx-');
    $writer = new Writer;
    $writer->openToFile($path);

    try {
        $first = true;
        foreach ($sheets as $name => $rows) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $first = false;
            $sheet->setName($name);

            foreach ($rows as $row) {
                $cells = array_map(fn ($value) => Cell::fromValue(
                    $value,
                    $value instanceof DateTimeInterface ? (new Style)->setFormat('yyyy-mm-dd') : null,
                ), $row);
                $writer->addRow(new Row($cells));
            }
        }
    } finally {
        $writer->close();
    }

    return $path;
}

it('imports new setup rows from an Excel upload and leaves existing records intact', function () {
    $this->actingAs(User::factory()->admin()->create());
    $path = writeSetupWorkbook([
        'Kakitangan' => [
            ['staff_no', 'name', 'email', 'faculty_code', 'department_code', 'grade', 'position'],
            ['0123', 'Pensyarah Ujian', 'pensyarah@example.com', 'f01', 'd01', 'DK45', 'Pensyarah'],
        ],
        'Kursus' => [
            ['code', 'name', 'credit_hours', 'faculty_code'],
            ['cs01', 'Pengaturcaraan', 3, 'f01'],
        ],
        'Fakulti' => [
            ['code', 'name'],
            ['f01', 'Fakulti Ujian'],
        ],
        'Jabatan' => [
            ['faculty_code', 'code', 'name'],
            ['f01', 'd01', 'Jabatan Ujian'],
        ],
        'Sesi Akademik' => [
            ['code', 'programme_type', 'academic_year', 'term', 'start_date', 'end_date'],
            ['261', '', '2026/2027', 1, new DateTimeImmutable('2026-01-01'), '2026-05-31'],
        ],
        'Kitaran' => [
            ['title', 'period_start', 'period_end'],
            ['LNPT Ujian', '2026-01-01', '2026-12-31'],
        ],
    ]);

    try {
        $file = UploadedFile::fake()->createWithContent('setup.xlsx', file_get_contents($path))->mimeType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        Livewire::test(CreateCycle::class)
            ->callAction('importSetupWorkbook', data: ['workbook' => [$file]])
            ->assertHasNoActionErrors()
            ->assertNotified('Import Excel selesai');

        $faculty = Faculty::sole();
        $staff = User::where('staff_no', '123')->sole();
        expect($staff->faculty_id)->toBe($faculty->id)
            ->and($staff->department_id)->toBe(Department::sole()->id)
            ->and($staff->role)->toBe(Role::Staff)
            ->and(Course::sole()->faculty_id)->toBe($faculty->id)
            ->and(AcademicSession::sole()->start_date->toDateString())->toBe('2026-01-01')
            ->and(Cycle::sole()->status)->toBe(CycleStatus::Draft);

        $faculty->update(['name' => 'Nama sedia ada']);
        expect(app(SetupWorkbook::class)->import($path))->toBe(['added' => 0, 'existing' => 6])
            ->and($faculty->refresh()->name)->toBe('Nama sedia ada');
    } finally {
        unlink($path);
    }
});

it('rolls back the workbook when a later row references missing data', function () {
    $path = writeSetupWorkbook([
        'Fakulti' => [
            ['code', 'name'],
            ['f01', 'Fakulti Ujian'],
        ],
        'Jabatan' => [
            ['faculty_code', 'code', 'name'],
            ['missing', 'd01', 'Jabatan Ujian'],
        ],
    ]);

    try {
        expect(fn () => app(SetupWorkbook::class)->import($path))
            ->toThrow(ValidationException::class, 'Jabatan baris 2');
        expect(Faculty::count())->toBe(0);
    } finally {
        unlink($path);
    }
});

it('downloads the setup workbook template with a guide and all six data sheets', function () {
    $path = tempnam(sys_get_temp_dir(), 'uis-template-');
    $reader = new Reader;

    try {
        app(SetupWorkbook::class)->writeTemplate($path);
        $reader->open($path);

        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[] = $sheet->getName();
        }

        expect($sheets)->toBe(['Panduan', 'Fakulti', 'Jabatan', 'Sesi Akademik', 'Kursus', 'Kakitangan', 'Kitaran']);
    } finally {
        $reader->close();
        unset($sheet, $row, $reader);
        @unlink($path);
    }
});

it('offers Excel actions on every setup page to administrators only', function () {
    $this->actingAs(User::factory()->admin()->create());

    foreach (['academic-sessions', 'courses', 'faculties', 'departments', 'staff'] as $page) {
        $this->get('/admin/'.$page)->assertOk()->assertSee('Import Excel')->assertSee('Export Excel');
    }

    $this->actingAs(User::factory()->hr()->create());
    $this->get('/admin/faculties')->assertOk()->assertDontSee('importSetupWorkbook')->assertDontSee('exportSetupWorkbook');
});

it('exports a scoped Excel download with formula-like text written as literal text', function () {
    $this->actingAs(User::factory()->admin()->create());
    Faculty::create(['code' => 'F01', 'name' => '=1+2']);

    Livewire::test(ManageFaculties::class)
        ->callAction('exportSetupWorkbook')
        ->assertFileDownloaded('Fakulti.xlsx');

    $path = tempnam(sys_get_temp_dir(), 'uis-export-');
    $reader = new Reader;

    try {
        app(SetupWorkbook::class)->writeExport($path, 'Fakulti');
        $reader->open($path);
        $names = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $names[] = $sheet->getName();
            if ($sheet->getName() === 'Fakulti') {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    if ($line === 2) {
                        $cell = $row->getCells()[1];
                        expect($cell)->toBeInstanceOf(StringCell::class)
                            ->and($cell->getValue())->toBe('=1+2');
                    }
                }
            }
        }

        expect($names)->toBe(['Panduan', 'Fakulti']);
    } finally {
        $reader->close();
        unset($sheet, $row, $reader);
        @unlink($path);
    }
});
