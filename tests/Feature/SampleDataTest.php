<?php

use App\Enums\Position;
use App\Models\Evaluation;
use App\Models\User;
use App\Support\DemoData;
use App\Support\EvaluatorChain;
use Database\Seeders\ComponentSeeder;
use Database\Seeders\DemoEvaluationSeeder;
use Database\Seeders\LeadershipSeeder;
use Database\Seeders\SampleFacultySeeder;
use Illuminate\Support\Facades\Hash;

/*
| Fictional sample data for demos and the online prototype: a full faculty whose PP1/PP2
| chain works, that the demo LNPT seeder can fill, and that never touches real accounts.
*/

beforeEach(function () {
    $this->seed([ComponentSeeder::class, LeadershipSeeder::class]);
});

it('creates a fictional faculty whose evaluator chain is complete', function () {
    $this->seed(SampleFacultySeeder::class);

    $staffNumbers = array_column(SampleFacultySeeder::STAFF, 0);
    $staff = User::whereIn('staff_no', $staffNumbers)->get();

    expect($staff)->toHaveCount(count(SampleFacultySeeder::STAFF))
        ->and($staff->every(fn (User $u) => DemoData::isSample($u)))->toBeTrue();

    // Every lecturer has a PP1 and PP2 from positions; the Dekan's come from the leadership.
    $staff->each(function (User $user) {
        $chain = EvaluatorChain::for($user);
        expect($chain['pp1'])->not->toBeNull()->and($chain['pp2'])->not->toBeNull();
    });

    $lecturer = User::where('staff_no', '9106')->sole();
    expect(EvaluatorChain::for($lecturer)['pp1']->position)->toBe(Position::KetuaJabatan->value)
        ->and(EvaluatorChain::for($lecturer)['pp2']->position)->toBe(Position::Dekan->value);

    // Running it again changes nothing.
    $this->seed(SampleFacultySeeder::class);
    expect(User::where('email', 'like', '%@'.DemoData::EMAIL_DOMAIN)->whereIn('staff_no', $staffNumbers)->count())
        ->toBe(count(SampleFacultySeeder::STAFF));
});

it('marks the placeholder leadership as sample accounts too', function () {
    expect(User::whereIn('staff_no', array_column(LeadershipSeeder::PEOPLE, 'staff_no'))->get())
        ->toHaveCount(2)
        ->each(fn ($user) => $user->email->toEndWith('@'.DemoData::EMAIL_DOMAIN));
});

it('never takes over a real account that uses a sample staff number', function () {
    $real = User::factory()->create(['staff_no' => '9105', 'email' => 'orang.sebenar@uis.edu.my']);

    $this->seed(SampleFacultySeeder::class);

    expect($real->fresh()->email)->toBe('orang.sebenar@uis.edu.my');
});

it('lets the demo LNPT seeder fill the sample faculty', function () {
    $this->seed([SampleFacultySeeder::class, DemoEvaluationSeeder::class]);

    // Everyone: 14 with demo data, and the Dekan with an empty LNPT to fill by hand.
    expect(Evaluation::count())->toBe(count(SampleFacultySeeder::STAFF));
});

it('in production uses the demo password and only touches sample staff', function () {
    $real = User::factory()->create(['grade' => 'DK45', 'position' => 'Pensyarah']);
    $this->app['env'] = 'production';

    // No demo password set: refuses before changing anything.
    config(['lnpt.demo.password' => null]);
    expect(fn () => app(SampleFacultySeeder::class)->run())->toThrow(RuntimeException::class, 'LNPT_DEMO_PASSWORD');
    expect(User::whereIn('staff_no', array_column(SampleFacultySeeder::STAFF, 0))->exists())->toBeFalse();

    // As on the server: in production db:seed only runs with --force.
    config(['lnpt.demo.password' => 'Demo-Prototaip-2026']);
    foreach ([SampleFacultySeeder::class, DemoEvaluationSeeder::class] as $seeder) {
        $this->artisan('db:seed', ['--class' => $seeder, '--force' => true])->assertSuccessful();
    }

    $sample = User::where('staff_no', '9106')->sole();
    expect(Hash::check('Demo-Prototaip-2026', $sample->password))->toBeTrue()
        ->and(Hash::check('password', $sample->password))->toBeFalse()
        ->and(Evaluation::where('user_id', $real->id)->exists())->toBeFalse()   // real staff untouched
        ->and(Hash::check('Demo-Prototaip-2026', $real->fresh()->password))->toBeFalse();
});
