<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Database\Seeders\LeadershipSeeder;

/** Write a CSV (with the UTF-8 BOM that export tools often add) and return its path. */
function staffCsv(array $lines): string
{
    $path = tempnam(sys_get_temp_dir(), 'staff').'.csv';
    file_put_contents($path, "\xEF\xBB\xBF".implode("\n", $lines)."\n");

    return $path;
}

const STAFF_HEADER = 'staff_no,name,email,faculty_code,faculty_name,department_code,department_name,is_head';

it('imports faculty, departments and lecturers, marking the head of department', function () {
    $file = staffCsv([
        STAFF_HEADER,
        '0600,Pensyarah Satu,satu@uis.edu.my,FMKK,FAKULTI MULTIMEDIA KREATIF & KOMPUTERAN,JK,JABATAN KOMPUTERAN,0',
        '162,Ketua Jabatan Satu,kj@uis.edu.my,FMKK,FAKULTI MULTIMEDIA KREATIF & KOMPUTERAN,JK,JABATAN KOMPUTERAN,1',
        '811,Pensyarah Tanpa Jabatan,tiga@uis.edu.my,fmkk,,,,0',
    ]);

    $this->artisan('lnpt:import-staff', ['file' => $file])->assertSuccessful();

    expect(Faculty::where('code', 'FMKK')->value('name'))->toBe('FAKULTI MULTIMEDIA KREATIF & KOMPUTERAN')
        ->and(Department::count())->toBe(1)
        ->and(User::count())->toBe(3);

    $lecturer = User::where('staff_no', '600')->first(); // leading zero removed
    expect($lecturer->department->code)->toBe('JK')
        ->and($lecturer->position)->toBe('Pensyarah')
        ->and($lecturer->grade)->toBeNull() // grade is HR's job
        ->and($lecturer->email_verified_at)->not->toBeNull()
        ->and(User::where('staff_no', '162')->value('position'))->toBe('Ketua Jabatan')
        ->and(User::where('staff_no', '811')->value('department_id'))->toBeNull();
});

it('can run again without duplicating, and never overwrites what HR set', function () {
    $file = staffCsv([STAFF_HEADER, '600,Pensyarah Satu,satu@uis.edu.my,FMKK,FMKK,JK,JABATAN KOMPUTERAN,0']);
    $this->artisan('lnpt:import-staff', ['file' => $file])->assertSuccessful();

    User::where('staff_no', '600')->update(['grade' => 'DK52', 'position' => 'Pensyarah Kanan']);

    $renamed = staffCsv([STAFF_HEADER, '600,Pensyarah Satu (nama baharu),satu@uis.edu.my,FMKK,FMKK,JK,JABATAN KOMPUTERAN,0']);
    $this->artisan('lnpt:import-staff', ['file' => $renamed])->assertSuccessful();

    $user = User::where('staff_no', '600')->sole();
    expect($user->name)->toBe('Pensyarah Satu (nama baharu)')
        ->and($user->grade->value)->toBe('DK52')
        ->and($user->position)->toBe('Pensyarah Kanan');
});

it('saves nothing on a dry run', function () {
    $file = staffCsv([STAFF_HEADER, '600,Pensyarah Satu,satu@uis.edu.my,FMKK,FMKK,JK,JABATAN KOMPUTERAN,0']);

    $this->artisan('lnpt:import-staff', ['file' => $file, '--dry-run' => true])->assertSuccessful();

    expect(User::count())->toBe(0)->and(Faculty::count())->toBe(0);
});

it('skips a row whose e-mail belongs to someone else, and rejects files missing columns', function () {
    User::factory()->create(['staff_no' => '999', 'email' => 'sama@uis.edu.my']);

    $this->artisan('lnpt:import-staff', ['file' => staffCsv([STAFF_HEADER, '600,Orang Lain,sama@uis.edu.my,FMKK,FMKK,,,0'])])
        ->assertSuccessful();
    expect(User::where('staff_no', '600')->exists())->toBeFalse();

    $this->artisan('lnpt:import-staff', ['file' => staffCsv(['staff_no,name', '600,Tiada E-mel'])])
        ->assertFailed();
});

it('seeds a dummy VC and DVC who are evaluators but are not evaluated themselves', function () {
    $this->seed(LeadershipSeeder::class);
    $this->seed(LeadershipSeeder::class); // safe to run twice

    expect(User::whereIn('staff_no', ['90001', '90002'])->count())->toBe(2)
        ->and(User::whereIn('staff_no', ['90001', '90002'])->whereNotNull('grade')->exists())->toBeFalse();
});
