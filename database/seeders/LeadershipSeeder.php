<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * DUMMY university leadership for local testing of the evaluator chain:
 *   Dean -> PP1 DVC (TNC), PP2 VC (NC);  Head of Department -> PP1 Dean, PP2 DVC.
 *
 * They have no grade, so "Buka penilaian" does not open an LNPT for them.
 * Staff numbers 90000+ are not real. Replace with real people when HR data arrives.
 * Their emails use the sample domain, so the demo seeders treat them as fictional too.
 * Safe to run again (matched by staff number).
 */
class LeadershipSeeder extends Seeder
{
    public const PEOPLE = [
        ['staff_no' => '90001', 'name' => 'Naib Canselor (Contoh)', 'email' => 'nc@'.DemoData::EMAIL_DOMAIN, 'position' => 'Naib Canselor'],
        ['staff_no' => '90002', 'name' => 'Timbalan Naib Canselor Akademik (Contoh)', 'email' => 'tnc.akademik@'.DemoData::EMAIL_DOMAIN, 'position' => 'Timbalan Naib Canselor'],
    ];

    public function run(): void
    {
        foreach (self::PEOPLE as $person) {
            $user = User::firstOrNew(['staff_no' => $person['staff_no']]);
            $user->fill([
                'name' => $person['name'],
                'email' => $person['email'],
                'position' => $person['position'],
                'grade' => null,
                'is_active' => true,
            ]);

            if (! $user->exists) {
                // Placeholders: nobody signs in as them. Never a known password on a real server.
                $user->password = app()->isProduction() ? Str::password(40) : 'password';
                $user->email_verified_at = now();
            }

            $user->save();
        }
    }
}
