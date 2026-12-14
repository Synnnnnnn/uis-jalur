<?php

namespace Database\Seeders;

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Jalur;
use App\Enums\Position;
use App\Enums\RecordSource;
use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Enums\ScoringMethod;
use App\Models\AcademicSession;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Course;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use App\Support\DemoData;
use App\Support\EvaluatorChain;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fills a "Demo LNPT 2026" cycle with dummy TERAS + JALUR data for every lecturer, using the
 * profiles in database/data/demo_evaluations.php.
 *
 * Locally: works on whoever is in the database (e.g. imported staff), passwords "password".
 * On a production server: only on the FICTIONAL staff from SampleFacultySeeder, with the
 * password from LNPT_DEMO_PASSWORD; it refuses if any real account would be touched.
 *
 *   php artisan db:seed --class=DemoEvaluationSeeder
 *
 * What it changes:
 *  - creates the cycle "Demo LNPT 2026" (open), and empties it first, so every run starts clean;
 *  - takes every active staff member who has a grade, except the Dekan and university
 *    leadership, gives each one profile (matched by position, then
 *    grade) and sets their password to "password" so you can log in as them;
 *  - uses the imported SP3 courses and session codes where they exist, so records read like
 *    the real thing;
 *  - PP1/PP2 are the real Ketua Jabatan and Dekan, found from staff positions
 *    (App\Support\EvaluatorChain); their password is also set to "password";
 *  - opens an EMPTY LNPT for the Dekan (PP1 TNC, PP2 NC), so she can try filling one in by
 *    hand while also acting as PP1 / PP2 for her staff;
 *  - removes the placeholder evaluators 90011/90012 that earlier versions of this seeder made.
 *
 * Needs a Ketua Jabatan in the lecturers' department and a Dekan in their faculty: set the
 * Jawatan in /admin -> Kakitangan first.
 */
class DemoEvaluationSeeder extends Seeder
{
    public const CYCLE_TITLE = 'Demo LNPT 2026';

    /** Placeholder evaluators made by earlier versions of this seeder; removed on every run. */
    public const OLD_PLACEHOLDERS = ['90011', '90012'];

    /** Used for {course1}..{course4} when no courses have been imported. */
    private const FALLBACK_COURSES = [
        'TDCS1023 FUNDAMENTALS OF PROGRAMMING',
        'TDCS2053 DATA STRUCTURE',
        'TDCS2063 OBJECT ORIENTED PROGRAMMING TECHNIQUE',
        'TDCS3103 WEB PROGRAMMING',
        'TDCS2073 MOBILE PROGRAMMING',
        'TDCS3113 OPERATING SYSTEM AND ADMINISTRATION',
        'TDCS2033 SYSTEM ANALYSIS & DESIGN METHODOLOGY',
        'TDCS3143 INTRODUCTION TO COMPUTER AND NETWORK SECURITY',
        'TDMM3403 MULTIMEDIA TECHNOLOGY',
        'TDCS3163 IT PROJECT MANAGEMENT',
    ];

    /** Only the fictional sample staff, as on a real server (used by the Simulate generator). */
    public bool $sampleOnly = false;

    public function __construct(private readonly OpenEvaluation $opener) {}

    public function run(): void
    {
        // Fails early (before anything changes) if production has no LNPT_DEMO_PASSWORD.
        $password = DemoData::password();
        // Hash once: the 'hashed' cast keeps a hash as it is, and hashing per account is slow.
        $password = Hash::make($password);

        if (! Component::where('scheme', ComponentSeeder::SCHEME)->exists()) {
            $this->command?->error('Rubrik belum dimuatkan. Jalankan dahulu: php artisan db:seed --class=ComponentSeeder');

            return;
        }

        $profiles = require database_path('data/demo_evaluations.php');
        $assignments = self::assign($profiles, $this->pickLecturers());

        if ($assignments === []) {
            $this->command?->error('Tiada pensyarah aktif yang mempunyai gred. Import kakitangan dan tetapkan gred dahulu.');

            return;
        }

        $lecturers = collect($assignments)->pluck('user');
        $deans = $this->pickDeans($lecturers);

        // Real evaluators from positions. Check them all before changing anything.
        $chains = $lecturers->map(fn (User $lecturer) => EvaluatorChain::for($lecturer));
        $deanChains = $deans->map(fn (User $dean) => EvaluatorChain::for($dean));
        $missing = [];

        foreach ($lecturers as $i => $lecturer) {
            foreach (['pp1' => 'PP1', 'pp2' => 'PP2'] as $key => $label) {
                if ($chains[$i][$key] === null) {
                    $missing[] = "Tiada {$label} untuk {$lecturer->name} ({$lecturer->position}, {$lecturer->department?->name}): "
                        .'perlukan Ketua Jabatan bagi jabatannya, Dekan bagi fakultinya, atau TNC/NC bagi pemimpin.';
                }
            }
        }

        if ($missing !== []) {
            foreach (array_unique($missing) as $message) {
                $this->command?->error($message);
            }
            $this->command?->line('Tetapkan Jawatan "Ketua Jabatan" dan "Dekan" di /admin -> Kakitangan, kemudian jalankan semula.');

            return;
        }

        // On a real server, never change a real person's password or LNPT.
        if (app()->isProduction()) {
            $real = $lecturers->concat($chains->pluck('pp1'))->concat($chains->pluck('pp2'))
                ->concat($deans)->concat($deanChains->pluck('pp1'))->concat($deanChains->pluck('pp2'))
                ->filter()->unique('id')->reject(fn (User $user) => DemoData::isSample($user));

            if ($real->isNotEmpty()) {
                $this->command?->error("Dibatalkan: {$real->count()} akaun sebenar akan terlibat. Dalam production, data demo hanya untuk kakitangan contoh (SampleFacultySeeder).");

                return;
            }
        }

        $summary = DB::transaction(function () use ($assignments, $chains, $deans, $deanChains, $password) {
            $cycle = $this->cycle();
            $sessions = $this->sessionCodes($cycle);
            $rows = [];

            // Start clean: records, reviews and component reviews cascade with the evaluations.
            Evaluation::where('cycle_id', $cycle->id)->get()->each->delete();

            foreach ($assignments as $i => ['user' => $lecturer, 'profile' => $profile]) {
                ['pp1' => $pp1, 'pp2' => $pp2] = $chains[$i];
                $vars = $this->courseNames($lecturer, $i);

                foreach ([$lecturer, $pp1, $pp2] as $user) {
                    $user->forceFill([
                        'password' => $password,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();
                }

                $evaluation = $this->seedProfile($cycle, $lecturer, $pp1, $pp2, $profile, $vars, $sessions);
                $rows[] = $this->summaryRow($evaluation, $profile);
            }

            // The Dekan fills her own LNPT by hand: open it empty, with her evaluators from positions.
            foreach ($deans as $i => $dean) {
                ['pp1' => $pp1, 'pp2' => $pp2] = $deanChains[$i];

                foreach (array_filter([$dean, $pp1, $pp2]) as $user) {
                    $user->forceFill([
                        'password' => $password,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                    ])->save();
                }

                $this->opener->open($cycle, $dean, $pp1, $pp2); // the cycle was emptied above, so a new draft
                $rows[] = ['Kosong (isi sendiri)', $dean->name, $dean->staff_no, $pp1?->name, $pp2?->name, EvaluationStatus::Draft->label(), '—', '—', '—'];
            }

            $this->removeOldPlaceholders();

            return $rows;
        });

        $this->command?->info('Kitaran "'.self::CYCLE_TITLE.'" sedia. Pensyarah, PP1 dan PP2 demo: kata laluan "password".');
        $this->command?->table(['Profil', 'Pensyarah', 'No. staf', 'PP1', 'PP2', 'Status', 'TERAS /60', 'JALUR /40', 'Jumlah'], $summary);
    }

    /** Earlier versions created "Ketua Jabatan (Contoh)" and "Dekan (Contoh)". Delete them if unused. */
    private function removeOldPlaceholders(): void
    {
        User::query()
            ->whereIn('staff_no', self::OLD_PLACEHOLDERS)
            ->where('email', 'like', '%@example.test')
            ->get()
            ->each(function (User $user): void {
                $stillReviewing = RecordReview::where('reviewer_id', $user->id)->exists()
                    || ComponentReview::where('reviewer_id', $user->id)->exists();

                if ($stillReviewing) {
                    $this->command?->warn("{$user->name} masih mempunyai semakan dalam kitaran lain; tidak dipadam.");

                    return;
                }

                $user->delete(); // evaluations they were tagged on keep going, with PP1/PP2 empty
                $this->command?->line("Dipadam: {$user->name} ({$user->staff_no}).");
            });
    }

    /**
     * Everyone given a filled-in profile: active staff with a grade, except the Dekan (who gets
     * an empty LNPT instead, see pickDeans) and university leadership (TNC, NC, evaluators
     * only). A Ketua Jabatan is included: they are PYD on their own LNPT and PP1 on their
     * lecturers'.
     */
    private function pickLecturers(): Collection
    {
        $reserved = [...array_column(LeadershipSeeder::PEOPLE, 'staff_no'), ...self::OLD_PLACEHOLDERS];
        $evaluatorsOnly = [Position::Dekan->value, Position::TimbalanNaibCanselor->value, Position::NaibCanselor->value];

        return User::query()
            ->with('department', 'faculty')
            ->where('is_active', true)
            ->where('role', Role::Staff)
            ->whereNotNull('grade')
            ->whereNotNull('staff_no')
            ->whereNotIn('staff_no', $reserved)
            // On a real server: only the fictional sample staff, never imported people.
            ->when(app()->isProduction() || $this->sampleOnly, fn ($q) => $q->where('email', 'like', '%@'.DemoData::EMAIL_DOMAIN))
            ->where(fn ($q) => $q->whereNull('position')->orWhereNotIn('position', $evaluatorsOnly))
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * The Dekan of each faculty in the demo. She evaluates her staff and fills her own LNPT by
     * hand, so she gets an empty LNPT rather than a profile.
     *
     * @param  Collection<int, User>  $lecturers
     * @return Collection<int, User>
     */
    private function pickDeans(Collection $lecturers): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where('role', Role::Staff)
            ->where('position', Position::Dekan->value)
            ->whereNotNull('grade')
            ->whereIn('faculty_id', $lecturers->pluck('faculty_id')->filter()->unique())
            // On a real server: only the fictional sample staff, never imported people.
            ->when(app()->isProduction() || $this->sampleOnly, fn ($q) => $q->where('email', 'like', '%@'.DemoData::EMAIL_DOMAIN))
            ->orderBy('id')
            ->get()
            ->values();
    }

    /**
     * Gives each lecturer one profile:
     *  1. a profile with a 'position' goes to the holder of that post (unused if nobody holds it);
     *  2. a profile with a 'grade' goes to a lecturer of that grade;
     *  3. profiles still unused go to lecturers still without one, in staff order;
     *  4. if there are more lecturers than profiles, the general profiles are used again.
     * Returns the lecturers in staff order.
     *
     * @param  array<string, array<string, mixed>>  $profiles
     * @return list<array{user: User, key: string, profile: array<string, mixed>}>
     */
    public static function assign(array $profiles, Collection $lecturers): array
    {
        $free = $lecturers->keyBy('id');
        $given = [];
        $unused = [];

        $take = function (callable $matches) use (&$free): ?User {
            $user = $free->first($matches);
            $user && $free->forget($user->id);

            return $user;
        };

        foreach ($profiles as $key => $profile) {
            if (isset($profile['position']) && ($user = $take(fn (User $u) => $u->position === $profile['position']))) {
                $given[] = ['user' => $user, 'key' => $key, 'profile' => $profile];
            }
        }

        foreach ($profiles as $key => $profile) {
            if (isset($profile['position'])) {
                continue;
            }

            $user = isset($profile['grade']) ? $take(fn (User $u) => $u->grade?->value === $profile['grade']) : null;

            if ($user) {
                $given[] = ['user' => $user, 'key' => $key, 'profile' => $profile];
            } else {
                $unused[$key] = $profile;
            }
        }

        $general = array_filter($profiles, fn (array $p) => ! isset($p['position']));
        $reuse = array_keys($general);
        $next = 0;

        foreach ($free as $user) {
            if ($unused !== []) {
                $key = array_key_first($unused);
                $profile = array_shift($unused);
            } elseif ($reuse !== []) {
                $key = $reuse[$next++ % count($reuse)];
                $profile = $general[$key];
            } else {
                break;
            }

            $given[] = ['user' => $user, 'key' => $key, 'profile' => $profile];
        }

        usort($given, fn (array $a, array $b) => $a['user']->id <=> $b['user']->id);

        return $given;
    }

    /** {course1}..{course4}: courses of the lecturer's faculty, a different set per lecturer. */
    private function courseNames(User $lecturer, int $index): array
    {
        $courses = Course::suggestionsFor($lecturer) ?: self::FALLBACK_COURSES;
        $vars = [];

        for ($n = 1; $n <= 4; $n++) {
            $vars["{course{$n}}"] = $courses[($index * 3 + $n - 1) % count($courses)];
        }

        return $vars;
    }

    /** 'I' / 'II' / 'III' -> real session codes starting in the cycle (semester 1, 2, 3), if loaded. */
    private function sessionCodes(Cycle $cycle): array
    {
        $first = fn (int $term) => AcademicSession::query()
            ->where('term', $term)
            ->whereDate('start_date', '>=', $cycle->period_start)
            ->whereDate('start_date', '<=', $cycle->period_end)
            ->orderBy('start_date')
            ->value('code');

        return array_filter(['I' => $first(1), 'II' => $first(2), 'III' => $first(3)]);
    }

    private function cycle(): Cycle
    {
        return Cycle::updateOrCreate(
            ['title' => self::CYCLE_TITLE],
            [
                'scheme' => ComponentSeeder::SCHEME,
                'period_start' => '2026-01-01',
                'period_end' => '2026-12-31',
                'status' => CycleStatus::Open,
            ],
        );
    }

    private function seedProfile(Cycle $cycle, User $lecturer, User $pp1, User $pp2, array $profile, array $vars, array $sessions): Evaluation
    {
        $evaluation = $this->opener->open($cycle, $lecturer, $pp1, $pp2);
        $jalur = Jalur::from($profile['jalur']);

        $evaluation->update([
            'jalur' => $jalur,
            'teaching_target' => $profile['teaching_target'] ?? $jalur->teachingTargetRange()['min'],
            'impact_path' => $profile['impact_path'] ?? null,
        ]);

        $components = Component::query()->applicableTo($evaluation)->get()->keyBy('code');

        foreach ($profile['records'] ?? [] as $code => $entries) {
            $this->addRecords($evaluation, $components[$code], $entries, $vars, $sessions);
        }

        $reviewed = $profile['reviewed'] ?? 'none';

        if ($reviewed === 'none') {
            return $evaluation->refresh();
        }

        if ($reviewed === 'submitted') {
            $evaluation->update([
                'status' => EvaluationStatus::Submitted,
                'declared_at' => now()->subDays(5),
                'submitted_at' => now()->subDays(5),
            ]);

            return $evaluation->refresh();
        }

        $evaluation->load('records');
        $this->review($evaluation, $components, $profile, ReviewStage::Pp1, $pp1);

        if ($reviewed === 'pp2') {
            $this->review($evaluation, $components, $profile, ReviewStage::Pp2, $pp2);
        }

        $evaluation->update([
            'status' => $reviewed === 'pp2' ? EvaluationStatus::Pp2Done : EvaluationStatus::Pp1Done,
            'declared_at' => now()->subDays(20),
            'submitted_at' => now()->subDays(20),
            'pp1_submitted_at' => now()->subDays(10),
            'pp2_submitted_at' => $reviewed === 'pp2' ? now()->subDays(3) : null,
        ]);

        return $evaluation->refresh();
    }

    /**
     * Ordinary components: one new record per entry. Criteria components (I-C, V-A): the records
     * already exist (OpenEvaluation made one per criterion), so only their evidence is filled.
     */
    private function addRecords(Evaluation $evaluation, Component $component, array $entries, array $vars = [], array $sessions = []): void
    {
        if ($component->criteria) {
            foreach ($entries as $index => $entry) {
                Record::where('evaluation_id', $evaluation->id)
                    ->where('component_id', $component->id)
                    ->where('criterion_key', (string) $index)
                    ->update(['evidence' => $entry['evidence'] ?? 'Contoh bukti (data demo)']);
            }

            return;
        }

        foreach ($entries as $index => $entry) {
            $source = RecordSource::from($entry['source'] ?? 'manual');

            Record::create([
                'evaluation_id' => $evaluation->id,
                'component_id' => $component->id,
                'title' => strtr($entry['title'], $vars),
                'session' => isset($entry['session']) ? ($sessions[$entry['session']] ?? $entry['session']) : null,
                // Every record needs evidence to be submitted (as in the prototype); for data from
                // another system, the reference to that system is the evidence.
                'evidence' => $entry['evidence'] ?? ($source === RecordSource::Manual
                    ? 'Contoh bukti (data demo)'
                    : "Diambil daripada {$source->label()} (data demo)"),
                'data' => array_diff_key($entry, array_flip(['title', 'session', 'evidence', 'source'])),
                'source' => $source,
                'source_ref' => $source === RecordSource::Manual ? null : "demo:{$component->code}:{$index}",
            ]);
        }
    }

    /**
     * One evaluator's review of every component, the way the PP pages will save it:
     *  - every record Sah (unless listed in 'rejected'), with a 1..5 score where the component
     *    is scored by judgement;
     *  - components with no records: "tiada rekod" confirmed;
     *  - J2-A2: one overall score.
     */
    private function review(Evaluation $evaluation, Collection $components, array $profile, ReviewStage $stage, User $reviewer): void
    {
        foreach ($components as $code => $component) {
            if ($component->method === ScoringMethod::Bonus) {
                continue; // bonus is off in this cycle
            }

            $sourceId = $component->shares_records_of
                ? $components[$component->shares_records_of]->id
                : $component->id;

            $records = $evaluation->records
                ->where('component_id', $sourceId)
                ->sortBy(fn (Record $r) => $r->criterion_key !== null ? (int) $r->criterion_key : $r->id)
                ->values();

            if ($records->isEmpty()) {
                ComponentReview::create([
                    'evaluation_id' => $evaluation->id,
                    'component_id' => $component->id,
                    'reviewer_id' => $reviewer->id,
                    'stage' => $stage,
                    'empty_confirmed' => true,
                ]);

                continue;
            }

            foreach ($records as $position => $record) {
                $reason = $profile['rejected'][$code][$position] ?? null;
                $score = null;
                $note = $reason;

                if ($reason === null && $component->method === ScoringMethod::Average) {
                    $score = $profile['scores'][$code][$position] ?? ($profile['default_score'] ?? 3);

                    if ($stage === ReviewStage::Pp2 && isset($profile['pp2'][$code][$position])) {
                        $note = "Diselaraskan oleh PP2 daripada {$score} (data demo).";
                        $score = $profile['pp2'][$code][$position];
                    }
                }

                RecordReview::create([
                    'record_id' => $record->id,
                    'component_id' => $component->id,
                    'reviewer_id' => $reviewer->id,
                    'stage' => $stage,
                    'status' => $reason === null ? ReviewStatus::Valid : ReviewStatus::Invalid,
                    'score' => $score,
                    'note' => $note,
                ]);
            }

            if ($component->method === ScoringMethod::Impact) {
                ComponentReview::create([
                    'evaluation_id' => $evaluation->id,
                    'component_id' => $component->id,
                    'reviewer_id' => $reviewer->id,
                    'stage' => $stage,
                    'overall_score' => $profile['overall'][$code] ?? 3,
                ]);
            }
        }
    }

    private function summaryRow(Evaluation $evaluation, array $profile): array
    {
        $row = [
            $profile['label'], $evaluation->pyd->name, $evaluation->pyd->staff_no,
            $evaluation->pp1?->name, $evaluation->pp2?->name, $evaluation->status->label(),
        ];

        if ($evaluation->status === EvaluationStatus::Draft) {
            return [...$row, '—', '—', '—'];
        }

        // Both evaluators done: the combined final mark. Waiting for PP2: PP1's marks so far.
        $scorer = app(EvaluationScorer::class);
        $result = $evaluation->status === EvaluationStatus::Pp2Done
            ? $scorer->final($evaluation)
            : $scorer->score($evaluation, ReviewStage::Pp1);

        return [...$row, number_format($result->teras, 2), number_format($result->jalur, 2), number_format($result->base(), 2)];
    }
}
