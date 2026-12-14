<?php

namespace App\Support;

use App\Enums\Grade;
use App\Enums\Position;
use App\Enums\Role;
use Database\Seeders\AcademicSampleSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoDataset
{
    public const CONNECTION = 'uis_demo';

    // Public UIS faculty names. Department groupings, subjects and register entries are demo fixtures.
    private const FACULTIES = [
        'FPPI' => ['Fakulti Pengajian Peradaban Islam', [
            'QSA' => ['Pengajian Al-Quran dan Al-Sunnah', 'Tafsir Tematik', 'Pengajian Hadis', 'Ilmu Qiraat'],
            'DPM' => ['Dakwah dan Pembangunan Masyarakat', 'Komunikasi Dakwah', 'Pembangunan Komuniti', 'Pengurusan Program Dakwah'],
            'BAS' => ['Bahasa Arab', 'Bahasa Arab Akademik', 'Terjemahan Arab', 'Linguistik Arab'],
        ]],
        'FSU' => ['Fakulti Syariah dan Undang-undang', [
            'SYR' => ['Syariah', 'Usul Fiqh', 'Fiqh Muamalat', 'Maqasid Syariah'],
            'UUD' => ['Undang-undang', 'Undang-undang Kontrak', 'Kaedah Penyelidikan Undang-undang', 'Undang-undang Jenayah'],
            'PTI' => ['Pengajian Islam dan Tadbir Urus', 'Pentadbiran Islam', 'Tadbir Urus Institusi', 'Etika Profesional'],
        ]],
        'FEPP' => ['Fakulti Ekonomi, Perakaunan dan Pengurusan', [
            'EKW' => ['Ekonomi dan Kewangan', 'Mikroekonomi', 'Kewangan Islam', 'Ekonomi Pembangunan'],
            'AKA' => ['Perakaunan', 'Perakaunan Kewangan', 'Pengauditan', 'Perakaunan Pengurusan'],
            'PPN' => ['Pengurusan dan Perniagaan', 'Pengurusan Sumber Manusia', 'Pemasaran Digital', 'Keusahawanan'],
            'SKT' => ['Sains Kuantitatif', 'Statistik Perniagaan', 'Analitik Data', 'Penyelidikan Operasi'],
        ]],
        'FMKK' => ['Fakulti Multimedia Kreatif dan Komputeran', [
            'KOM' => ['Komputeran', 'Asas Pengaturcaraan', 'Struktur Data', 'Kejuruteraan Perisian'],
            'ITK' => ['Teknologi Maklumat', 'Rangkaian Komputer', 'Keselamatan Maklumat', 'Pangkalan Data'],
            'MKR' => ['Multimedia Kreatif', 'Reka Bentuk Interaksi', 'Animasi Digital', 'Produksi Media Interaktif'],
        ]],
        'FP' => ['Fakulti Pendidikan', [
            'PIS' => ['Pendidikan Islam', 'Pedagogi Pendidikan Islam', 'Pentaksiran Pendidikan', 'Amali Pengajaran'],
            'PBA' => ['Pendidikan Bahasa', 'Pengajaran Bahasa', 'Kajian Wacana', 'Pembangunan Bahan Bahasa'],
            'KPD' => ['Kurikulum dan Pedagogi', 'Reka Bentuk Kurikulum', 'Teknologi Pendidikan', 'Penyelidikan Pendidikan'],
        ]],
        'FSS' => ['Fakulti Sains Sosial', [
            'KOD' => ['Komunikasi', 'Teori Komunikasi', 'Perhubungan Awam', 'Penulisan Media'],
            'MDS' => ['Media dan Penyiaran', 'Produksi Video', 'Penyiaran Audio', 'Kewartawanan Digital'],
            'PSO' => ['Pengajian Sosial', 'Sosiologi', 'Kaedah Penyelidikan Sosial', 'Psikologi Komuniti'],
        ]],
    ];

    public static function active(): bool
    {
        return app()->isLocal() && app(SimulatedTraffic::class)->hasDataset();
    }

    /**
     * Keep sessions, cache and the queue on the real database whichever database the app's data
     * comes from, so the demo switch and sign-ins are not lost when demo mode changes.
     */
    public static function pinInfrastructureTo(string $connection): void
    {
        foreach (['session.connection', 'cache.stores.database.connection', 'cache.stores.database.lock_connection', 'queue.connections.database.connection'] as $key) {
            if (config($key) === null) {
                config([$key => $connection]);
            }
        }
    }

    /**
     * Runs $callback with the mock database as the default connection (for seeders and models).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function using(callable $callback): mixed
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);

        try {
            return $callback();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    public static function query(string $model): Builder
    {
        if (static::active()) {
            return $model::on(self::CONNECTION);
        }

        return $model::query();
    }

    /**
     * Makes sure the mock database exists, is migrated and has data: 300 fictional staff in six
     * faculties, the sample faculty, one account per role and the "Demo LNPT 2026" cycle.
     */
    public function prepare(): void
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('The UIS demo dataset is local only.');
        }

        set_time_limit(0);

        $path = config('database.connections.'.self::CONNECTION.'.database');
        if ($path !== ':memory:' && ! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            $handle = fopen($path, 'x');

            if ($handle === false) {
                throw new RuntimeException('The demo database could not be created.');
            }

            fclose($handle);
        }

        $this->migrate('migrate');
        $connection = DB::connection(self::CONNECTION);

        if (! $connection->table('faculties')->exists()) {
            $connection->transaction(fn () => $this->seed($connection));
            self::using(fn () => app(DemoGenerator::class)->generate(DemoGenerator::SIZES[0]));
        }
    }

    /**
     * Rebuilds the mock database from scratch with $extraLecturers more sample lecturers.
     *
     * @return array{lecturers: int, evaluations: int}
     */
    public function regenerate(int $extraLecturers): array
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('The UIS demo dataset is local only.');
        }

        set_time_limit(0);
        $this->prepare();
        $this->migrate('migrate:fresh');
        $connection = DB::connection(self::CONNECTION);
        $connection->transaction(fn () => $this->seed($connection));

        return self::using(fn () => app(DemoGenerator::class)->generate($extraLecturers));
    }

    private function migrate(string $command): void
    {
        $status = Artisan::call($command, ['--database' => self::CONNECTION, '--force' => true]);

        if ($status !== 0) {
            throw new RuntimeException('The demo database schema could not be prepared.');
        }
    }

    /** @return array<string, int> */
    public function totals(): array
    {
        if (! self::active()) {
            return [];
        }

        $db = DB::connection(self::CONNECTION);

        return [
            'Fakulti' => $db->table('faculties')->count(),
            'Jabatan' => $db->table('departments')->count(),
            'Kakitangan' => $db->table('users')->count(),
            'Kursus' => $db->table('courses')->count(),
            'Sesi Akademik' => $db->table('academic_sessions')->count(),
        ];
    }

    private function seed(Connection $db): void
    {
        $now = now()->toDateTimeString();
        $timestamps = ['created_at' => $now, 'updated_at' => $now];
        $placements = [];

        foreach (self::FACULTIES as $facultyCode => [$faculty, $departments]) {
            $facultyId = $db->table('faculties')->insertGetId(['code' => $facultyCode, 'name' => $faculty] + $timestamps);

            foreach ($departments as $code => $definition) {
                $department = $definition[0];
                $subjects = array_slice($definition, 1);
                $departmentId = $db->table('departments')->insertGetId([
                    'faculty_id' => $facultyId,
                    'code' => $code,
                    'name' => 'Jabatan '.$department,
                ] + $timestamps);

                $placements[] = [$facultyId, $departmentId];
                foreach ($subjects as $index => $subject) {
                    $db->table('courses')->insert([
                        'code' => sprintf('DEMO-%s%02d', $code, $index + 1),
                        'name' => $subject,
                        'credit_hours' => 3,
                        'faculty_id' => $facultyId,
                    ] + $timestamps);
                }
            }
        }

        foreach (['DIPLOMA', 'IJAZAH SARJANA MUDA'] as $programme) {
            foreach (AcademicSampleSeeder::SESSIONS as [$code, $year, $term, $start, $end]) {
                $db->table('academic_sessions')->insert([
                    'code' => $code,
                    'programme_type' => $programme,
                    'academic_year' => $year,
                    'term' => $term,
                    'start_date' => $start,
                    'end_date' => $end,
                ] + $timestamps);
            }
        }

        $password = Hash::make(Str::random(48));
        $grades = [Grade::DK41, Grade::DK45, Grade::DK52, Grade::DK54];
        $staff = [];
        $facultyLeads = [];

        for ($index = 0; $index < SimulatedTraffic::PROFILES; $index++) {
            [$facultyId, $departmentId] = $placements[$index % count($placements)];
            $position = match (true) {
                ! isset($facultyLeads[$facultyId]) => Position::Dekan,
                $index < count($placements) * 2 => Position::KetuaJabatan,
                default => Position::Pensyarah,
            };
            $facultyLeads[$facultyId] = true;

            $staff[] = [
                'staff_no' => sprintf('D%04d', $index + 1),
                'name' => SimulatedTraffic::profileName($index),
                'email' => sprintf('demo%04d@sampel.uis.test', $index + 1),
                'password' => $password,
                'faculty_id' => $facultyId,
                'department_id' => $departmentId,
                'grade' => $grades[$index % count($grades)]->value,
                'position' => $position->value,
                'role' => Role::Staff->value,
                // A few inactive lecturers, but every Ketua Jabatan and Dekan stays active (PP1/PP2).
                'is_active' => $position !== Position::Pensyarah || $index % 23 !== 22,
                'email_verified_at' => $now,
            ] + $timestamps;
        }

        foreach (array_chunk($staff, 50) as $chunk) {
            $db->table('users')->insert($chunk);
        }
    }
}
