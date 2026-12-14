<?php

namespace App\Actions\Setup;

use App\Actions\Staff\ImportStaff;
use App\Enums\CycleStatus;
use App\Enums\Grade;
use App\Enums\Position;
use App\Models\AcademicSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Cycle;
use App\Models\Faculty;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use ZipArchive;

class SetupWorkbook
{
    private const HEADERS = [
        'Fakulti' => ['code', 'name'],
        'Jabatan' => ['faculty_code', 'code', 'name'],
        'Sesi Akademik' => ['code', 'programme_type', 'academic_year', 'term', 'start_date', 'end_date'],
        'Kursus' => ['code', 'name', 'credit_hours', 'faculty_code'],
        'Kakitangan' => ['staff_no', 'name', 'email', 'faculty_code', 'department_code', 'grade', 'position'],
        'Kitaran' => ['title', 'period_start', 'period_end'],
    ];

    private const CODE = ['required', 'string', 'max:20'];

    private const NAME = ['required', 'string', 'max:255'];

    public function writeTemplate(string $destination): void
    {
        $writer = new Writer;
        $writer->openToFile($destination);

        try {
            foreach (self::HEADERS as $name => $columns) {
                $sheet = $name === 'Fakulti' ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName($name);
                $writer->addRow(Row::fromValues($columns));
            }
        } finally {
            $writer->close();
        }
    }

    /** @return array{added: int, existing: int} */
    public function import(string $path): array
    {
        $rows = $this->read($path);

        return DB::transaction(function () use ($rows): array {
            $result = ['added' => 0, 'existing' => 0];

            // Parents are inserted before dependants even if Excel sheets were reordered.
            foreach (self::HEADERS as $sheet => $columns) {
                foreach ($rows[$sheet] ?? [] as $line => $values) {
                    try {
                        $record = $this->add($sheet, $values);
                    } catch (ValidationException $exception) {
                        $this->invalid($sheet." baris {$line}: ".$exception->validator->errors()->first());
                    }

                    $result[$record->wasRecentlyCreated ? 'added' : 'existing']++;
                }
            }

            AuditLog::record('setup.excel_imported', null, $result);

            return $result;
        });
    }

    /** @return array<string, array<int, array<string, string|null>>> */
    private function read(string $path): array
    {
        $this->validateArchive($path);

        $reader = new Reader;
        $sheets = [];
        $total = 0;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $name = $sheet->getName();
                $columns = self::HEADERS[$name] ?? null;

                if ($columns === null || isset($sheets[$name])) {
                    $this->invalid("Helaian tidak dikenali atau berulang: {$name}. Gunakan templat UIS Jalur.");
                }

                $sheets[$name] = [];
                $hasHeading = false;

                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $this->rowValues($row, $name, $line);
                    if (! $hasHeading) {
                        if ($values !== $columns) {
                            $this->invalid("Tajuk lajur helaian {$name} mesti mengikut templat.");
                        }

                        $hasHeading = true;

                        continue;
                    }

                    if ($values === []) {
                        continue;
                    }

                    if (count($values) > count($columns) || ++$total > 2000) {
                        $this->invalid("Helaian {$name} baris {$line} melebihi lajur templat atau had 2,000 rekod.");
                    }

                    $sheets[$name][$line] = array_combine($columns, array_pad($values, count($columns), null));
                }
            }
        } catch (OpenSpoutException) {
            $this->invalid('Fail Excel tidak dapat dibaca. Simpan semula sebagai .xlsx menggunakan templat.');
        } finally {
            $reader->close();
        }

        if ($total === 0) {
            $this->invalid('Tiada rekod untuk diimport.');
        }

        return $sheets;
    }

    private function validateArchive(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('Fail mestilah dalam format Excel .xlsx.');
        }

        try {
            $size = 0;
            for ($i = 0; $i < $archive->numFiles; $i++) {
                $size += (int) ($archive->statIndex($i)['size'] ?? 0);
            }

            if ($size > 50 * 1024 * 1024 || $archive->locateName('xl/workbook.xml') === false) {
                $this->invalid('Fail Excel tidak sah atau terlalu besar selepas dinyahmampat.');
            }
        } finally {
            $archive->close();
        }
    }

    /** @return list<string|null> */
    private function rowValues(Row $row, string $sheet, int $line): array
    {
        $values = [];
        foreach ($row->getCells() as $cell) {
            $value = $cell->getValue();
            if ($cell instanceof FormulaCell || (! is_scalar($value) && ! $value instanceof DateTimeInterface && $value !== null)) {
                $this->invalid("Helaian {$sheet} baris {$line} mesti mengandungi nilai biasa atau tarikh, tanpa formula.");
            }

            $value = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : trim((string) $value);
            $values[] = $value === '' ? null : $value;
        }

        while ($values !== [] && end($values) === null) {
            array_pop($values);
        }

        return $values;
    }

    /** @param array<string, string|null> $values */
    private function add(string $sheet, array $values): Model
    {
        foreach (['code', 'faculty_code', 'department_code', 'grade'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = Str::upper($values[$key]);
            }
        }

        return match ($sheet) {
            'Fakulti' => $this->faculty($values),
            'Jabatan' => $this->department($values),
            'Sesi Akademik' => $this->academicSession($values),
            'Kursus' => $this->course($values),
            'Kakitangan' => $this->staff($values),
            'Kitaran' => $this->cycle($values),
        };
    }

    private function faculty(array $values): Faculty
    {
        $data = Validator::make($values, ['code' => self::CODE, 'name' => self::NAME])->validate();

        return Faculty::firstOrCreate(['code' => $data['code']], ['name' => $data['name']]);
    }

    private function department(array $values): Model
    {
        $data = Validator::make($values, ['code' => self::CODE, 'name' => self::NAME, 'faculty_code' => self::CODE])->validate();

        return $this->findFaculty($data['faculty_code'])->departments()
            ->firstOrCreate(['code' => $data['code']], ['name' => $data['name']]);
    }

    private function academicSession(array $values): AcademicSession
    {
        $data = Validator::make($values, [
            'code' => self::CODE,
            'programme_type' => ['nullable', 'string', 'max:100'],
            'academic_year' => ['nullable', 'string', 'max:50'],
            'term' => ['nullable', 'integer', 'between:1,3'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ])->validate();

        return AcademicSession::firstOrCreate(
            ['code' => $data['code'], 'programme_type' => $data['programme_type'] ?? ''],
            $data,
        );
    }

    private function course(array $values): Course
    {
        $data = Validator::make($values, [
            'code' => ['required', 'string', 'max:100'],
            'name' => self::NAME,
            'credit_hours' => ['nullable', 'integer', 'between:0,20'],
            'faculty_code' => ['nullable', 'string', 'max:20'],
        ])->validate();

        if (! AcademicSession::query()->exists()) {
            $this->invalid('Tambah sesi akademik terlebih dahulu sebelum mengimport kursus.');
        }

        return Course::firstOrCreate(['code' => $data['code']], [
            'name' => $data['name'],
            'credit_hours' => $data['credit_hours'] ?? null,
            'faculty_id' => isset($data['faculty_code']) ? $this->findFaculty($data['faculty_code'])->id : null,
        ]);
    }

    private function staff(array $values): User
    {
        $values['staff_no'] = ImportStaff::normalizeStaffNo($values['staff_no'] ?? null);
        $values['email'] = Str::lower($values['email'] ?? '');

        $data = Validator::make($values, [
            'staff_no' => self::CODE,
            'name' => self::NAME,
            'email' => ['required', 'email', 'max:255'],
            'faculty_code' => self::CODE,
            'department_code' => self::CODE,
            'grade' => ['nullable', Rule::enum(Grade::class)],
            'position' => ['nullable', Rule::enum(Position::class)],
        ])->validate();

        $faculty = $this->findFaculty($data['faculty_code']);
        $department = $faculty->departments()->where('code', $data['department_code'])->first();
        if ($department === null) {
            $this->invalid('Kod jabatan tidak sepadan dengan fakulti.');
        }

        $existing = User::where('staff_no', $data['staff_no'])->first();
        $owner = User::where('email', $data['email'])->first();
        if (($existing !== null || $owner !== null) && ($existing === null || ! $existing->is($owner))) {
            $this->invalid('Nombor staf atau e-mel bertembung dengan akaun sedia ada.');
        }

        if ($existing !== null) {
            return $existing;
        }

        $staff = new User([
            'staff_no' => $data['staff_no'],
            'name' => $data['name'],
            'email' => $data['email'],
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
            'grade' => $data['grade'] ?? null,
            'position' => $data['position'] ?? Position::Pensyarah->value,
            'password' => Str::password(32),
            'is_active' => true,
        ]);
        $staff->email_verified_at = now();
        $staff->save();

        return $staff;
    }

    private function cycle(array $values): Cycle
    {
        $data = Validator::make($values, [
            'title' => self::NAME,
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ])->validate();

        return Cycle::firstOrCreate($data, ['scheme' => 'teras_jalur_2026', 'status' => CycleStatus::Draft]);
    }

    private function findFaculty(string $code): Faculty
    {
        return Faculty::where('code', $code)->first() ?? $this->invalid('Kod fakulti tidak dijumpai.');
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['workbook' => $message]);
    }
}
