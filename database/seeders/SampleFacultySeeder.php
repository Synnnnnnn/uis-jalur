<?php

namespace Database\Seeders;

use App\Enums\Grade;
use App\Enums\Position;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * FICTIONAL staff for demos and the online prototype: one faculty, two departments and 15
 * people with realistic Malaysian names, grades and positions. None of them are real people.
 *
 *   php artisan db:seed --class=SampleFacultySeeder
 *   php artisan db:seed --class=DemoEvaluationSeeder     # then fill their LNPTs
 *
 * Structure (so the PP1/PP2 chain works: lecturer -> Ketua Jabatan -> Dekan):
 *   Fakulti Sains & Teknologi Maklumat (FSTM)
 *     Dekan
 *     Jabatan Sains Komputer:      Ketua Jabatan, Ketua Program, 5 lecturers
 *     Jabatan Teknologi Maklumat:  Ketua Jabatan, 6 lecturers
 * The Dekan's own PP1/PP2 (TNC, NC) come from LeadershipSeeder.
 *
 * Emails end in @sampel.uis.test (never delivered; marks the account as sample data).
 * Staff numbers 9101-9115. Safe to run again: matched by staff number.
 * Password: "password" locally; LNPT_DEMO_PASSWORD on a production server.
 */
class SampleFacultySeeder extends Seeder
{
    public const FACULTY = ['code' => 'FSTM', 'name' => 'FAKULTI SAINS & TEKNOLOGI MAKLUMAT'];

    public const DEPARTMENTS = [
        'JSK' => 'JABATAN SAINS KOMPUTER',
        'JTM' => 'JABATAN TEKNOLOGI MAKLUMAT',
    ];

    /** [staff_no, name, email name, department, grade, position] */
    public const STAFF = [
        ['9101', 'ROSLINA BINTI AHMAD TARMIZI', 'roslina', 'JSK', 'DK54', 'Dekan'],
        ['9102', 'MOHD HAFIZ BIN ZAINUDDIN', 'hafiz.zainuddin', 'JSK', 'DK52', 'Ketua Jabatan'],
        ['9103', 'NURUL AIN BINTI KAMARUDDIN', 'nurulain', 'JTM', 'DK52', 'Ketua Jabatan'],
        ['9104', 'TAN WEI LING', 'weiling.tan', 'JSK', 'DK45', 'Ketua Program'],
        ['9105', 'AHMAD FARIS BIN ROSLAN', 'faris.roslan', 'JSK', 'DK45', 'Pensyarah'],
        ['9106', 'SITI AISYAH BINTI MOHD NOOR', 'aisyah.noor', 'JSK', 'DK45', 'Pensyarah'],
        ['9107', 'KUMARAN A/L SUBRAMANIAM', 'kumaran', 'JSK', 'DK54', 'Pensyarah'],
        ['9108', 'NUR FATIHAH BINTI ISMAIL', 'fatihah.ismail', 'JSK', 'DK41', 'Pensyarah'],
        ['9109', 'MUHAMMAD AIMAN BIN SHAHRUL', 'aiman.shahrul', 'JSK', 'DK52', 'Pensyarah'],
        ['9110', 'LIM CHEE KEONG', 'cheekeong.lim', 'JTM', 'DK45', 'Pensyarah'],
        ['9111', 'NOR AZLINA BINTI HASHIM', 'azlina.hashim', 'JTM', 'DK45', 'Pensyarah'],
        ['9112', 'ZULKIFLI BIN ABDUL RAHMAN', 'zulkifli', 'JTM', 'DK54', 'Pensyarah'],
        ['9113', 'PRIYA A/P RAJENDRAN', 'priya.rajendran', 'JTM', 'DK45', 'Pensyarah'],
        ['9114', 'AMIRUL HAKIM BIN AZMAN', 'amirul.azman', 'JTM', 'DK41', 'Pensyarah'],
        ['9115', 'FARAH NADIA BINTI YUSOF', 'farahnadia', 'JTM', 'DK45', 'Pensyarah'],
    ];

    public function run(): void
    {
        $password = Hash::make(DemoData::password()); // once, not per account

        $faculty = Faculty::updateOrCreate(['code' => self::FACULTY['code']], ['name' => self::FACULTY['name']]);

        $departments = collect(self::DEPARTMENTS)->map(fn (string $name, string $code) => Department::updateOrCreate(
            ['faculty_id' => $faculty->id, 'code' => $code],
            ['name' => $name],
        ));

        foreach (self::STAFF as [$staffNo, $name, $emailName, $department, $grade, $position]) {
            $user = User::firstOrNew(['staff_no' => $staffNo]);

            // Never take over a real account that happens to use the same staff number.
            if ($user->exists && ! DemoData::isSample($user)) {
                $this->command?->warn("Langkau {$staffNo}: nombor staf ini milik akaun sebenar.");

                continue;
            }

            $user->fill([
                'name' => $name,
                'email' => "{$emailName}@".DemoData::EMAIL_DOMAIN,
                'faculty_id' => $faculty->id,
                'department_id' => $departments[$department]->id,
                'grade' => Grade::from($grade),
                'position' => Position::from($position)->value,
                'is_active' => true,
            ]);
            $user->password = $password;
            $user->email_verified_at ??= now();
            $user->save();
        }

        $this->command?->info(count(self::STAFF).' kakitangan contoh sedia ('.self::FACULTY['code'].'). Seterusnya: php artisan db:seed --class=DemoEvaluationSeeder');
    }
}
