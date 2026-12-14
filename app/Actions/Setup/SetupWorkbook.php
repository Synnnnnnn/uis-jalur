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
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\DemoDataset;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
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
        'Kakitangan' => ['staff_no', 'name', 'email', 'faculty_code', 'department_code', 'grade', 'position', 'is_active'],
        'Kitaran' => [
            'title', 'period_start', 'period_end', 'scheme', 'status',
            'pyd_opens_at', 'pyd_closes_at', 'pp1_opens_at', 'pp1_closes_at', 'pp2_opens_at', 'pp2_closes_at',
            'pp1_weight', 'combine_confirmed', 'rules_confirmed', 'bonus_enabled', 'min_policy', 'index_policy',
        ],
    ];

    private const CODE = ['required', 'string', 'max:20'];

    private const NAME = ['required', 'string', 'max:255'];

    public function writeTemplate(string $destination, ?string $onlySheet = null): void
    {
        $this->writeWorkbook($destination, $onlySheet, includeData: false);
    }

    public function writeExport(string $destination, ?string $onlySheet = null): void
    {
        $this->writeWorkbook($destination, $onlySheet, includeData: true);
    }

    private function writeWorkbook(string $destination, ?string $onlySheet, bool $includeData): void
    {
        $writer = new Writer;
        $writer->openToFile($destination);

        try {
            $writer->getCurrentSheet()->setName('Panduan');
            $writer->addRows([
                Row::fromValues(['Panduan Excel UIS Jalur']),
                Row::fromValues(['Pilih tab data di bahagian bawah. Kekalkan tajuk lajur seperti templat.']),
                Row::fromValues(['Gunakan tarikh Excel atau YYYY-MM-DD dan kod yang sama pada helaian berkaitan.']),
                Row::fromValues(['Untuk medan ya/tidak, guna 1 atau 0. Tinggalkan nilai pilihan kosong untuk menggunakan nilai lalai.']),
                Row::fromValues(['Import menambah rekod baharu sahaja. Akaun kakitangan menggunakan tetapan semula kata laluan.']),
                Row::fromValues(['Helaian', 'Lajur wajib', 'Keterangan']),
            ]);

            $guide = [
                'Fakulti' => ['code, name', 'Contoh kod: F01'],
                'Jabatan' => ['faculty_code, code, name', 'faculty_code mesti wujud dalam Fakulti.'],
                'Sesi Akademik' => ['code, start_date, end_date', 'term menerima 1 hingga 3.'],
                'Kursus' => ['code, name', 'Perlu sekurang-kurangnya satu Sesi Akademik. faculty_code ialah pilihan.'],
                'Kakitangan' => ['staff_no, name, email', 'Perlu sekurang-kurangnya satu jabatan. Nyatakan faculty_code jika mengisi department_code.'],
                'Kitaran' => ['title, period_start, period_end', 'Status: draft, open atau closed. Tarikh peranan dan dasar pemarkahan adalah pilihan.'],
            ];
            $sheets = $onlySheet === null ? self::HEADERS : [$onlySheet => self::HEADERS[$onlySheet]];

            foreach (array_keys($sheets) as $name) {
                $writer->addRow(Row::fromValues([$name, ...$guide[$name]]));
            }

            foreach ($sheets as $name => $columns) {
                $writer->addNewSheetAndMakeItCurrent()->setName($name);
                $writer->addRow(Row::fromValues($columns));

                if ($includeData) {
                    foreach ($this->exportRows($name) as $values) {
                        $writer->addRow(new Row(array_map(
                            fn ($value): Cell => is_string($value) ? new StringCell($value, null) : Cell::fromValue($value),
                            $values,
                        )));
                    }
                }
            }
        } finally {
            $writer->close();
        }
    }

    /** @return iterable<list<string|int|bool|null>> */
    private function exportRows(string $sheet): iterable
    {
        $query = match ($sheet) {
            'Fakulti' => DemoDataset::query(Faculty::class),
            'Jabatan' => DemoDataset::query(Department::class)->with('faculty'),
            'Sesi Akademik' => DemoDataset::query(AcademicSession::class),
            'Kursus' => DemoDataset::query(Course::class)->with('faculty'),
            'Kakitangan' => DemoDataset::query(User::class)->with(['faculty', 'department'])->whereNotNull('staff_no'),
            'Kitaran' => DemoDataset::query(Cycle::class),
            default => throw new InvalidArgumentException('Invalid setup sheet.'),
        };

        foreach ($query->lazyById() as $record) {
            yield match (true) {
                $record instanceof Faculty => [$record->code, $record->name],
                $record instanceof Department => [$record->faculty?->code, $record->code, $record->name],
                $record instanceof AcademicSession => [
                    $record->code, $record->programme_type, $record->academic_year, $record->term,
                    $this->exportDate($record->getAttribute('start_date')), $this->exportDate($record->getAttribute('end_date')),
                ],
                $record instanceof Course => [$record->code, $record->name, $record->credit_hours, $record->faculty?->code],
                $record instanceof User => [
                    $record->staff_no, $record->name, $record->email, $record->faculty?->code, $record->department?->code,
                    $record->grade?->value, $record->position, (int) $record->is_active,
                ],
                $record instanceof Cycle => [
                    $record->title, $this->exportDate($record->getAttribute('period_start')), $this->exportDate($record->getAttribute('period_end')),
                    $record->scheme, (string) $record->getRawOriginal('status'),
                    $record->opensOn('pyd')?->format('Y-m-d'), $record->closesOn('pyd')?->format('Y-m-d'),
                    $record->opensOn('pp1')?->format('Y-m-d'), $record->closesOn('pp1')?->format('Y-m-d'),
                    $record->opensOn('pp2')?->format('Y-m-d'), $record->closesOn('pp2')?->format('Y-m-d'),
                    (int) $record->setting('pp1_weight'), (int) $record->setting('combine_confirmed'),
                    (int) $record->setting('rules_confirmed'), (int) $record->setting('bonus_enabled'),
                    (string) $record->setting('min_policy'), (string) $record->setting('index_policy'),
                ],
            };
        }
    }

    private function exportDate(mixed $date): ?string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return is_string($date) && $date !== '' ? substr($date, 0, 10) : null;
    }

    /** @return array{added: int, existing: int} */
    public function import(string $path, ?string $onlySheet = null): array
    {
        $rows = $this->read($path, $onlySheet);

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
    private function read(string $path, ?string $onlySheet): array
    {
        $this->validateArchive($path);

        $reader = new Reader;
        $sheets = [];
        $total = 0;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $name = $sheet->getName();

                if ($name === 'Panduan') {
                    continue;
                }

                if ($onlySheet !== null && $name !== $onlySheet) {
                    $this->invalid("Gunakan templat {$onlySheet}. Helaian {$name} tidak boleh diimport dari halaman ini.");
                }

                $columns = self::HEADERS[$name] ?? null;

                if ($columns === null || isset($sheets[$name])) {
                    $this->invalid("Helaian tidak dikenali atau berulang: {$name}. Gunakan templat UIS Jalur.");
                }

                $sheets[$name] = [];
                $hasHeading = false;

                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $this->rowValues($row, $name, $line);
                    if (! $hasHeading) {
                        $legacy = match ($name) {
                            'Kakitangan' => array_slice($columns, 0, 7),
                            'Kitaran' => array_slice($columns, 0, 3),
                            default => $columns,
                        };

                        if ($values !== $columns && $values !== $legacy) {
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

            $value = match (true) {
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                is_bool($value) => $value ? '1' : '0',
                default => trim((string) $value),
            };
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
            default => throw new InvalidArgumentException('Invalid setup sheet.'),
        };
    }

    /** @param array<string, string|null> $values */
    private function faculty(array $values): Faculty
    {
        $data = Validator::make($values, ['code' => self::CODE, 'name' => self::NAME])->validate();

        return Faculty::firstOrCreate(['code' => $data['code']], ['name' => $data['name']]);
    }

    /** @param array<string, string|null> $values */
    private function department(array $values): Model
    {
        $data = Validator::make($values, ['code' => self::CODE, 'name' => self::NAME, 'faculty_code' => self::CODE])->validate();

        return $this->findFaculty($data['faculty_code'])->departments()
            ->firstOrCreate(['code' => $data['code']], ['name' => $data['name']]);
    }

    /** @param array<string, string|null> $values */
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

        $data['programme_type'] ??= '';

        return AcademicSession::firstOrCreate(
            ['code' => $data['code'], 'programme_type' => $data['programme_type']],
            $data,
        );
    }

    /** @param array<string, string|null> $values */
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

    /** @param array<string, string|null> $values */
    private function staff(array $values): User
    {
        $values['staff_no'] = ImportStaff::normalizeStaffNo($values['staff_no'] ?? null);
        $values['email'] = Str::lower($values['email'] ?? '');

        $data = Validator::make($values, [
            'staff_no' => self::CODE,
            'name' => self::NAME,
            'email' => ['required', 'email', 'max:255'],
            'faculty_code' => ['nullable', 'required_with:department_code', 'max:20'],
            'department_code' => ['nullable', 'max:20'],
            'grade' => ['nullable', Rule::enum(Grade::class)],
            'position' => ['nullable', Rule::enum(Position::class)],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $existing = User::where('staff_no', $data['staff_no'])->first();
        $owner = User::where('email', $data['email'])->first();
        if (($existing !== null || $owner !== null) && ($existing === null || ! $existing->is($owner))) {
            $this->invalid('Nombor staf atau e-mel bertembung dengan akaun sedia ada.');
        }

        if ($existing !== null) {
            return $existing;
        }

        if (! Department::query()->exists()) {
            $this->invalid('Tambah jabatan terlebih dahulu sebelum mengimport kakitangan.');
        }

        $faculty = isset($data['faculty_code']) ? $this->findFaculty($data['faculty_code']) : null;
        $department = isset($data['department_code']) ? $faculty?->departments()->where('code', $data['department_code'])->first() : null;
        if (isset($data['department_code']) && $department === null) {
            $this->invalid('Kod jabatan tidak sepadan dengan fakulti.');
        }

        $staff = new User([
            'staff_no' => $data['staff_no'],
            'name' => $data['name'],
            'email' => $data['email'],
            'faculty_id' => $faculty?->id,
            'department_id' => $department?->id,
            'grade' => $data['grade'] ?? null,
            'position' => $data['position'] ?? Position::Pensyarah->value,
            'password' => Str::password(32),
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : true,
        ]);
        $staff->forceFill(['email_verified_at' => now()]);
        $staff->save();

        return $staff;
    }

    /** @param array<string, string|null> $values */
    private function cycle(array $values): Cycle
    {
        $data = Validator::make($values, [
            'title' => self::NAME,
            'period_start' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
        ])->validate();

        $optional = Validator::make($values, [
            'scheme' => ['nullable', Rule::in(['teras_jalur_2026'])],
            'status' => ['nullable', Rule::enum(CycleStatus::class)],
            'pyd_opens_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE],
            'pyd_closes_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE, Rule::when(filled($values['pyd_opens_at'] ?? null), 'after_or_equal:pyd_opens_at')],
            'pp1_opens_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE],
            'pp1_closes_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE, Rule::when(filled($values['pp1_opens_at'] ?? null), 'after_or_equal:pp1_opens_at')],
            'pp2_opens_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE],
            'pp2_closes_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Cycle::EARLIEST_DATE, Rule::when(filled($values['pp2_opens_at'] ?? null), 'after_or_equal:pp2_opens_at')],
            'pp1_weight' => ['nullable', 'integer', 'between:0,100'],
            'combine_confirmed' => ['nullable', 'boolean'],
            'rules_confirmed' => ['nullable', 'boolean'],
            'bonus_enabled' => ['nullable', 'boolean'],
            'min_policy' => ['nullable', Rule::in(['warn', 'factor'])],
            'index_policy' => ['nullable', Rule::in(['count', 'category'])],
        ])->validate();
        $settings = Cycle::DEFAULT_SETTINGS;

        foreach (array_intersect_key($optional, $settings) as $key => $value) {
            if ($value === null) {
                continue;
            }

            $settings[$key] = match (true) {
                is_bool($settings[$key]) => (bool) $value,
                is_int($settings[$key]) => (int) $value,
                default => $value,
            };
        }

        $existing = Cycle::where('title', $data['title'])
            ->whereDate('period_start', $data['period_start'])
            ->whereDate('period_end', $data['period_end'])
            ->first();

        return $existing ?? Cycle::create([
            ...$data,
            ...array_diff_key($optional, $settings),
            'scheme' => $optional['scheme'] ?? 'teras_jalur_2026',
            'status' => $optional['status'] ?? CycleStatus::Draft,
            'settings' => $settings,
        ]);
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
