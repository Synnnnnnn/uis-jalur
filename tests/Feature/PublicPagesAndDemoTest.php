<?php

use App\Filament\Pages\Demo;
use App\Filament\Resources\Cycles\Pages\CreateCycle;
use App\Models\Cycle;
use App\Models\Faculty;
use App\Models\User;
use App\Support\DemoDataset;
use App\Support\DemoGenerator;
use App\Support\SimulatedTraffic;
use Database\Seeders\DemoEvaluationSeeder;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

it('keeps terms and privacy on hold and sends unknown pages home', function () {
    $this->get('/login')->assertOk()->assertDontSee('Terma dan Syarat')->assertDontSee('Dasar Privasi');

    $this->get('/terms')->assertRedirect(route('home'));
    $this->get('/privacy')->assertRedirect(route('home'));
    $this->get('/tiada-halaman-ini')->assertRedirect(route('home'))->assertSessionHas('status');

    $user = User::factory()->create();
    $this->actingAs($user)->get('/tiada-halaman-ini')->assertRedirect(route('home'));
    $this->get('/')->assertRedirect($user->homeUrl());

    // Files and JSON keep a plain 404.
    $this->get('/tiada.png')->assertNotFound();
    $this->getJson('/tiada-halaman-ini')->assertNotFound();
});

it('serves crawler metadata using the configured public origin', function () {
    config(['app.url' => 'https://uis.example.test']);

    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Disallow: /admin')
        ->assertSee('Sitemap: https://uis.example.test/sitemap.xml');

    $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('https://uis.example.test/login')
        ->assertDontSee('/terms')
        ->assertDontSee('/admin');
});

it('shows the Simulate sidebar only to local admins without live or demo header controls', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/cycles/create')->assertOk()
        ->assertSee('Simulate')
        ->assertSee('/admin/demo')
        ->assertDontSee('uis-admin-modes');
    $this->get('/admin/demo')->assertOk()->assertSee('300')->assertSee('Profil demo berdaftar');

    $this->actingAs(User::factory()->hr()->create());
    $this->get('/admin/demo')->assertForbidden();

    $this->actingAs(User::factory()->admin()->create());
    $this->app->detectEnvironment(fn () => 'production');

    $this->get('/admin/demo')->assertForbidden();
    $this->get('/simulation/cursors/login')->assertNotFound();
});

function switchDemo(): TestResponse
{
    return test()->withSession(['_token' => 'demo'])->post(route('simulation.demo-mode'), ['_token' => 'demo']);
}

it('shows only cursors of people on the current screen and keeps a synthetic activity log', function () {
    config(['database.connections.uis_demo.database' => ':memory:']);
    $this->app->detectEnvironment(fn () => 'local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $this->getJson('/simulation/cursors/login')->assertOk()->assertExactJson([]);

    switchDemo()->assertRedirect(route('login'));
    $this->assertGuest();
    $this->getJson('/simulation/cursors/login')->assertExactJson([]);

    app(SimulatedTraffic::class)->toggleCursors();

    $login = $this->getJson('/simulation/cursors/login')->assertOk()->assertJsonStructure([['name', 'action', 'x', 'y']])->json();
    expect($login)->not->toBeEmpty();

    foreach (range(0, 40) as $step) {
        $this->travel(5)->seconds();
        foreach (['login', 'dashboard', 'lnpt.mine'] as $screen) {
            foreach (app(SimulatedTraffic::class)->cursors($screen) as $cursor) {
                expect($cursor['screen'])->toBe($screen)
                    ->and($cursor['action'])->not->toBe(SimulatedTraffic::OTHER_TAB);
            }
        }
    }

    $this->getJson('/simulation/cursors/admin')->assertExactJson([]);
    $this->get('/login')->assertOk()->assertSee('/simulation/cursors/login');
    $this->actingAs($admin)->get('/admin/demo')->assertOk()->assertSee('Log aktiviti demo')->assertDontSee('simulation/cursors/');
});

it('runs the whole app on the mock database in demo mode and leaves the real one alone', function () {
    // A file, as in real use: rebuilding an in-memory database would start a new, empty one.
    config(['database.connections.uis_demo.database' => tempnam(sys_get_temp_dir(), 'uis-demo')]);
    $this->app->detectEnvironment(fn () => 'local');
    Faculty::create(['code' => 'REAL', 'name' => 'Fakulti Asal']);
    $admin = User::factory()->admin()->create();
    $hrEmail = DemoGenerator::ACCOUNTS['hr'][1];

    $this->actingAs($admin)->get('/admin/demo')->assertOk()->assertSee('Mod demo: Mati')->assertSee('Jana data demo');
    $this->get('/login')->assertDontSee('Mod demo: log masuk sebagai');

    // On: everyone is signed out, and the login page offers the demo roles.
    $this->actingAs($admin);
    switchDemo()->assertRedirect(route('login'));
    $this->assertGuest();

    $login = $this->get('/login')->assertOk()->assertSee('Mod demo: log masuk sebagai');
    foreach (DemoGenerator::ACCOUNTS as [$label, $email]) {
        $login->assertSee($label)->assertSee($email);
    }

    // The demo HR account exists only in the mock database, and signs in there.
    expect(User::where('email', $hrEmail)->exists())->toBeFalse();
    $this->withSession(['_token' => 'demo'])
        ->post(route('login.store'), ['_token' => 'demo', 'email' => $hrEmail, 'password' => 'password'])
        ->assertRedirect();
    $this->assertAuthenticated();

    $this->get('/admin/faculties')->assertOk()->assertSee('Fakulti Pengajian Peradaban Islam')->assertDontSee('Fakulti Asal');
    $this->get('/admin/staff')->assertOk()->assertSee('D0001');
    $this->get('/admin/staff/create')->assertOk(); // the mock database can be changed freely

    [$staff, $evaluations] = DemoDataset::using(fn () => [
        User::where('email', 'like', '%@sampel.uis.test')->whereNotNull('grade')->count(),
        Cycle::where('title', DemoEvaluationSeeder::CYCLE_TITLE)->firstOrFail()->evaluations()->count(),
    ]);
    expect($staff)->toBeGreaterThan(300)->and($evaluations)->toBeGreaterThan(300)
        ->and(Faculty::count())->toBe(1)
        ->and(User::count())->toBe(1)
        ->and(Cycle::count())->toBe(0);

    // Regenerate with more lecturers.
    $this->actingAs($admin);
    Livewire::test(Demo::class)
        ->mountAction('generateDemoData')
        ->set('mountedActions.0.data.lecturers', (string) DemoGenerator::SIZES[1])
        ->callMountedAction()
        ->assertRedirect(route('login'));
    expect(DemoDataset::using(fn () => User::where('email', 'like', 'pensyarah%@sampel.uis.test')->count()))->toBe(DemoGenerator::SIZES[1]);

    // Off: signed out again, back on the real data; demo accounts no longer sign in.
    $this->actingAs($admin);
    switchDemo()->assertRedirect(route('login'));
    $this->assertGuest();
    $this->get('/login')->assertDontSee('Mod demo: log masuk sebagai');
    $this->withSession(['_token' => 'demo'])
        ->post(route('login.store'), ['_token' => 'demo', 'email' => $hrEmail, 'password' => 'password']);
    $this->assertGuest();

    // Only local admins can switch.
    $this->actingAs(User::factory()->hr()->create());
    switchDemo()->assertForbidden();
});

it('refuses cycle dates before 2026 and labels every add button Create new', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateCycle::class)
        ->fillForm([
            'title' => 'LNPT 2025',
            'period_start' => '2025-01-01',
            'period_end' => '2025-12-31',
            'pyd_opens_at' => '2025-06-01',
        ])
        ->call('create')
        ->assertHasFormErrors(['period_start', 'pyd_opens_at']);

    expect(Cycle::count())->toBe(0);

    $this->get('/admin/cycles')->assertOk()->assertSee('Create new');
    $this->get('/admin/evaluations')->assertOk()->assertSee('Create new')->assertDontSee('Buka penilaian seorang PYD');
});
