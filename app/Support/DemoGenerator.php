<?php

namespace App\Support;

use App\Enums\Grade;
use App\Enums\Position;
use App\Enums\Role;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\ComponentSeeder;
use Database\Seeders\DemoEvaluationSeeder;
use Database\Seeders\LeadershipSeeder;
use Database\Seeders\SampleFacultySeeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Fills the LOCAL database with fictional data for a demo, from Simulate: the sample faculty,
 * many extra sample lecturers, one sign-in account for each role and the "Demo LNPT 2026" cycle
 * with an LNPT for every sample lecturer.
 *
 * Only sample accounts (@sampel.uis.test) are created or changed; imported staff are never
 * touched. Every sample account signs in with "password". Safe to run again.
 */
class DemoGenerator
{
    /** Lecturer counts offered in Simulate, on top of the 15 people of SampleFacultySeeder. */
    public const SIZES = [25, 75, 150];

    /** First staff number of the generated lecturers (the sample faculty uses 9101-9115). */
    private const FIRST_STAFF_NO = 9201;

    /**
     * The sign-in buttons on the login page in demo mode: role => [label, email].
     * PYD, PP1 and PP2 are people of the sample faculty: a lecturer, her Ketua Jabatan, her Dekan.
     */
    public const ACCOUNTS = [
        'admin' => ['Pentadbir', 'pentadbir@'.DemoData::EMAIL_DOMAIN],
        'hr' => ['HR', 'hr@'.DemoData::EMAIL_DOMAIN],
        'pyd' => ['PYD (Pensyarah)', 'faris.roslan@'.DemoData::EMAIL_DOMAIN],
        'pp1' => ['PP1 (Ketua Jabatan)', 'hafiz.zainuddin@'.DemoData::EMAIL_DOMAIN],
        'pp2' => ['PP2 (Dekan)', 'roslina@'.DemoData::EMAIL_DOMAIN],
    ];

    private const FIRST_NAMES = [
        ['MUHAMMAD', 'BIN'], ['NUR', 'BINTI'], ['AHMAD', 'BIN'], ['SITI', 'BINTI'], ['MOHD', 'BIN'],
        ['NURUL', 'BINTI'], ['ABDUL', 'BIN'], ['FARAH', 'BINTI'], ['HAZIQ', 'BIN'], ['AISYAH', 'BINTI'],
        ['IKHWAN', 'BIN'], ['NADIA', 'BINTI'], ['SYAFIQ', 'BIN'], ['ZULAIKHA', 'BINTI'], ['AMIRUL', 'BIN'],
        ['HANIS', 'BINTI'], ['IRFAN', 'BIN'], ['BALQIS', 'BINTI'], ['FIKRI', 'BIN'], ['ATIQAH', 'BINTI'],
    ];

    private const SECOND_NAMES = ['HAKIM', 'AIN', 'IMAN', 'HIDAYAH', 'FAIZ', 'IZZATI', 'DANIAL', 'SOFEA', 'ARIF', 'HUSNA', 'RIDZUAN', 'AQILAH'];

    private const FATHERS = ['ISMAIL', 'ABDULLAH', 'RAHMAN', 'YUSOF', 'HASHIM', 'OTHMAN', 'SALLEH', 'IBRAHIM', 'ZAKARIA', 'KAMARUDDIN', 'MOKHTAR', 'HASSAN', 'AZIZ', 'JAMALUDDIN'];

    private string $password = '';

    /** @return array{lecturers: int, evaluations: int} */
    public function generate(int $extraLecturers): array
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('Demo data is generated on a local instance only.');
        }

        set_time_limit(0);
        $this->password = Hash::make(DemoData::password());

        app(ComponentSeeder::class)->run();
        app(LeadershipSeeder::class)->run();
        app(SampleFacultySeeder::class)->run();

        $this->lecturers(max(0, $extraLecturers));
        $this->roleAccounts();

        $seeder = app(DemoEvaluationSeeder::class);
        $seeder->sampleOnly = true;
        $seeder->run();

        $cycle = Cycle::query()->where('title', DemoEvaluationSeeder::CYCLE_TITLE)->first();

        return [
            'lecturers' => User::query()->where('email', 'like', '%@'.DemoData::EMAIL_DOMAIN)->whereNotNull('grade')->count(),
            'evaluations' => $cycle?->evaluations()->count() ?? 0,
        ];
    }

    /** Sign-in accounts for the login page that exist in this database: role => [label, email]. */
    public static function availableAccounts(): array
    {
        $existing = User::query()
            ->whereIn('email', array_column(self::ACCOUNTS, 1))
            ->where('is_active', true)
            ->pluck('email')
            ->all();

        return array_filter(self::ACCOUNTS, fn (array $account): bool => in_array($account[1], $existing, true));
    }

    private function lecturers(int $count): void
    {
        $departments = Department::query()
            ->whereIn('code', array_keys(SampleFacultySeeder::DEPARTMENTS))
            ->whereHas('faculty', fn ($q) => $q->where('code', SampleFacultySeeder::FACULTY['code']))
            ->get()
            ->values();
        $grades = [Grade::DK41, Grade::DK45, Grade::DK45, Grade::DK52, Grade::DK54];

        for ($i = 0; $i < $count; $i++) {
            $staffNo = (string) (self::FIRST_STAFF_NO + $i);
            $user = User::firstOrNew(['staff_no' => $staffNo]);

            // Never take over a real account that happens to use the same staff number.
            if ($user->exists && ! DemoData::isSample($user)) {
                continue;
            }

            $department = $departments[$i % $departments->count()];
            $user->fill([
                'name' => $this->name($i),
                'email' => "pensyarah{$staffNo}@".DemoData::EMAIL_DOMAIN,
                'faculty_id' => $department->faculty_id,
                'department_id' => $department->id,
                'grade' => $grades[$i % count($grades)],
                'position' => Position::Pensyarah->value,
                'is_active' => true,
            ]);
            $user->password = $this->password;
            $user->email_verified_at ??= now();
            $user->save();
        }
    }

    private function roleAccounts(): void
    {
        foreach (['admin' => [Role::Admin, '90101'], 'hr' => [Role::Hr, '90102']] as $key => [$role, $staffNo]) {
            [$label, $email] = self::ACCOUNTS[$key];
            $user = User::firstOrNew(['email' => $email]);
            $user->fill([
                'name' => "{$label} (Demo)",
                'staff_no' => $user->staff_no ?? $staffNo,
                'grade' => null,
                'position' => $label,
                'is_active' => true,
            ]);
            $user->role = $role;
            $user->password = $this->password;
            $user->email_verified_at ??= now();
            $user->save();
        }
    }

    private function name(int $i): string
    {
        [$first, $link] = self::FIRST_NAMES[$i % count(self::FIRST_NAMES)];
        $second = self::SECOND_NAMES[intdiv($i, count(self::FIRST_NAMES)) % count(self::SECOND_NAMES)];
        $father = self::FATHERS[($i * 7) % count(self::FATHERS)];

        return "{$first} {$second} {$link} {$father}";
    }
}
