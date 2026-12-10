<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

/*
| Safety nets for running on a real server: no well-known passwords from seeders, and a
| console command to create the first admin with a strong password.
*/

it('creates an admin with a generated password and shows it once', function () {
    $this->artisan('lnpt:create-admin', ['email' => 'Admin@UIS.edu.my', '--name' => 'Pentadbir', '--generate' => true])
        ->expectsOutputToContain('shown once')
        ->assertSuccessful();

    $admin = User::where('email', 'admin@uis.edu.my')->sole();

    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $admin->password))->toBeFalse();
});

it('creates an HR officer with a typed password, and refuses a taken email or a mismatch', function () {
    $this->artisan('lnpt:create-admin', ['email' => 'hr@uis.edu.my', '--name' => 'Pegawai HR', '--hr' => true])
        ->expectsQuestion('Password (hidden)', 'Kuat-Sangat-2026!')
        ->expectsQuestion('Type the password again', 'Kuat-Sangat-2026!')
        ->assertSuccessful();

    expect(User::where('email', 'hr@uis.edu.my')->sole()->role)->toBe(Role::Hr);

    $this->artisan('lnpt:create-admin', ['email' => 'hr@uis.edu.my', '--name' => 'Lagi', '--generate' => true])
        ->assertFailed();

    $this->artisan('lnpt:create-admin', ['email' => 'baru@uis.edu.my', '--name' => 'Baru'])
        ->expectsQuestion('Password (hidden)', 'Kuat-Sangat-2026!')
        ->expectsQuestion('Type the password again', 'lain')
        ->assertFailed();
});

it('never seeds the development admin or known passwords in production', function () {
    $this->app['env'] = 'production';

    // As on the server: in production db:seed only runs with --force.
    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::where('email', 'admin@example.com')->exists())->toBeFalse();

    User::whereIn('staff_no', ['90001', '90002'])->get()
        ->each(fn (User $placeholder) => expect(Hash::check('password', $placeholder->password))->toBeFalse());
});
