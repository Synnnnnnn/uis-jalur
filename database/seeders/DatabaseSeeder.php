<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Real lecturers come from the staff import (php artisan lnpt:import-staff ...).
     */
    public function run(): void
    {
        $this->call([
            ComponentSeeder::class,
            LeadershipSeeder::class, // dummy VC and DVC (random passwords in production)
        ]);

        // Never create the well-known development admin on a real server.
        if (app()->isProduction()) {
            $this->command?->warn('Production: no development admin created. Run: php artisan lnpt:create-admin');

            return;
        }

        // Local development admin (acts as HR for now). No grade: not evaluated.
        User::factory()->admin()->create([
            'name' => 'Pentadbir LNPT',
            'email' => 'admin@example.com',
            'staff_no' => '1',
            'grade' => null,
            'position' => 'Pentadbir sistem',
        ]);

        // Sample sessions and courses until the real SP3 export is imported.
        $this->call(AcademicSampleSeeder::class);
    }
}
