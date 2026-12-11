<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Faculty;
use Illuminate\Database\Seeder;

/**
 * SAMPLE academic sessions and courses, so the "Sesi" and course fields have options before
 * the real SP3 export is imported (php artisan lnpt:import-academic ...).
 *
 *   php artisan db:seed --class=AcademicSampleSeeder
 *
 * Sessions: the three semesters that START in 2026, so they fall inside the demo cycle
 * (Demo LNPT 2026, 2026-01-01 to 2026-12-31) and DemoEvaluationSeeder maps I / II / III to
 * real codes: 252 (Sem 2), 253 (Sem 3), 261 (Sem 1 of 2026/2027). Dates are approximate.
 *
 * Courses: 10 FSTM courses, linked to the FSTM faculty so sample lecturers see them first.
 *
 * Safe to run again: sessions match on (code, programme type), courses on code. A real SP3
 * import with the same codes simply updates these rows.
 */
class AcademicSampleSeeder extends Seeder
{
    public const PROGRAMME_TYPE = 'DIPLOMA';

    /** [code, academic year, term, start date, end date] */
    public const SESSIONS = [
        ['252', '2025/2026', 2, '2026-03-02', '2026-07-10'],
        ['253', '2025/2026', 3, '2026-07-27', '2026-09-18'],
        ['261', '2026/2027', 1, '2026-10-05', '2027-02-19'],
    ];

    /** [code, name, credit hours] — the last digit of the code is the credit hours. */
    public const COURSES = [
        ['TDCS1023', 'FUNDAMENTALS OF PROGRAMMING', 3],
        ['TDCS2053', 'DATA STRUCTURE', 3],
        ['TDCS2063', 'OBJECT ORIENTED PROGRAMMING TECHNIQUE', 3],
        ['TDCS3103', 'WEB PROGRAMMING', 3],
        ['TDCS2073', 'MOBILE PROGRAMMING', 3],
        ['TDCS3113', 'OPERATING SYSTEM AND ADMINISTRATION', 3],
        ['TDCS2033', 'SYSTEM ANALYSIS & DESIGN METHODOLOGY', 3],
        ['TDCS3143', 'INTRODUCTION TO COMPUTER AND NETWORK SECURITY', 3],
        ['TDMM3403', 'MULTIMEDIA TECHNOLOGY', 3],
        ['TDCS3163', 'IT PROJECT MANAGEMENT', 3],
    ];

    public function run(): void
    {
        foreach (self::SESSIONS as [$code, $year, $term, $start, $end]) {
            AcademicSession::updateOrCreate(
                ['code' => $code, 'programme_type' => self::PROGRAMME_TYPE],
                [
                    'academic_year' => $year,
                    'term' => $term,
                    'start_date' => $start,
                    'end_date' => $end,
                ],
            );
        }

        // Same faculty as SampleFacultySeeder (matched by code), so the order of seeders doesn't matter.
        $faculty = Faculty::firstOrCreate(
            ['code' => SampleFacultySeeder::FACULTY['code']],
            ['name' => SampleFacultySeeder::FACULTY['name']],
        );

        foreach (self::COURSES as [$code, $name, $credits]) {
            Course::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'credit_hours' => $credits, 'faculty_id' => $faculty->id],
            );
        }

        $this->command?->info(count(self::SESSIONS).' sesi dan '.count(self::COURSES).' kursus contoh sedia.');
    }
}
