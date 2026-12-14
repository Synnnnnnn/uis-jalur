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

it('shows only synthetic cursors for the current screen and keeps a synthetic activity log', function () {
    config(['database.connections.uis_demo.database' => ':memory:']);
    $this->app->detectEnvironment(fn () => 'local');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);
    $this->getJson('/simulation/cursors/login')->assertOk()->assertExactJson([]);

    Livewire::test(Demo::class)
        ->callAction('toggleDemoData')
        ->assertSee('Log aktiviti demo');

    $this->getJson('/simulation/cursors/login')->assertExactJson([]);

    Livewire::test(Demo::class)->callAction('toggleCursors');

    $login = $this->getJson('/simulation/cursors/login')->assertOk()->assertJsonStructure([['name', 'action', 'x', 'y']])->json();
    expect($login)->not->toBeEmpty();
    foreach ($login as $cursor) {
        expect($cursor['screen'])->toBe('login');
    }

    $this->getJson('/simulation/cursors/admin')->assertExactJson([]);
    $this->get('/admin/demo')->assertOk()->assertSee('Log aktiviti demo')->assertDontSee('simulation/cursors/');
    auth()->logout();
    $this->get('/login')->assertOk()->assertSee('/simulation/cursors/login');
    $this->actingAs($admin);

    Livewire::test(Demo::class)->callAction('toggleDemoData');

    $this->getJson('/simulation/cursors/login')->assertExactJson([]);
    expect(User::count())->toBe(1);
});

it('switches all five setup lists between fictional demo data and existing local data', function () {
    $this->app->detectEnvironment(fn () => 'local');
    config(['database.connections.uis_demo.database' => ':memory:']);
    $this->actingAs(User::factory()->admin()->create());
    Faculty::create(['code' => 'REAL', 'name' => 'Fakulti Asal']);

    $this->get('/admin/faculties')->assertOk()->assertSee('Fakulti Asal');

    Livewire::test(Demo::class)->callAction('toggleDemoData')->assertSee('Tukar ke data biasa');

    expect(app(DemoDataset::class)->totals())->toBe([
        'Fakulti' => 6,
        'Jabatan' => 19,
        'Kakitangan' => 300,
        'Kursus' => 57,
        'Sesi Akademik' => 6,
    ]);
    expect(Faculty::count())->toBe(1)->and(User::count())->toBe(1);

    foreach ([
        'faculties' => 'Fakulti Pengajian Peradaban Islam',
        'departments' => 'Jabatan Bahasa Arab',
        'staff' => 'D0001',
        'courses' => 'DEMO-',
        'academic-sessions' => '2026/2027',
    ] as $page => $fixture) {
        $this->get('/admin/'.$page)->assertOk()->assertSee($fixture)->assertDontSee('Fakulti Asal');
    }

    $this->get('/admin/staff/create')->assertForbidden();
    $this->get('/admin/faculties')->assertDontSee('importSetupWorkbook');

    Livewire::test(Demo::class)->callAction('toggleDemoData')->assertSee('Tukar ke data demo');

    $this->get('/admin/faculties')->assertSee('Fakulti Asal')->assertDontSee('Fakulti Pengajian Peradaban Islam');

    Livewire::test(Demo::class)->callAction('toggleDemoData');

    expect(app(DemoDataset::class)->totals()['Kakitangan'])->toBe(300);
});

it('never shows the cursor of someone looking at another tab', function () {
    $this->app->detectEnvironment(fn () => 'local');
    config(['database.connections.uis_demo.database' => ':memory:']);
    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(Demo::class)->callAction('toggleDemoData')->callAction('toggleCursors');

    foreach (range(0, 40) as $second) {
        $this->travel(5)->seconds();
        foreach (['login', 'dashboard', 'lnpt.mine'] as $screen) {
            foreach (app(SimulatedTraffic::class)->cursors($screen) as $cursor) {
                expect($cursor['action'])->not->toBe(SimulatedTraffic::OTHER_TAB)
                    ->and($cursor['screen'])->toBe($screen);
            }
        }
    }
});

it('switches demo mode from the sidebar, generates demo data and offers role logins', function () {
    $this->app->detectEnvironment(fn () => 'local');
    config(['database.connections.uis_demo.database' => ':memory:']);
    $real = User::factory()->create(['email' => 'real@uis.edu.my', 'staff_no' => '501', 'grade' => 'DK45']);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->get('/admin/demo')->assertOk()->assertSee('Mod demo: Mati')->assertSee('Jana data demo');
    $this->withSession(['_token' => 'demo'])->post(route('simulation.demo-mode'), ['_token' => 'demo'])->assertRedirect();
    $this->get('/admin/demo')->assertSee('Mod demo: Hidup');

    Livewire::test(Demo::class)
        ->callAction('generateDemoData', ['size' => DemoGenerator::SIZES[0]])
        ->assertNotified();

    $cycle = Cycle::where('title', DemoEvaluationSeeder::CYCLE_TITLE)->firstOrFail();
    expect(User::where('email', 'like', '%@sampel.uis.test')->whereNotNull('grade')->count())->toBeGreaterThan(30)
        ->and($cycle->evaluations()->count())->toBeGreaterThan(30)
        ->and($cycle->evaluations()->where('user_id', $real->id)->exists())->toBeFalse()
        ->and(DemoGenerator::availableAccounts())->toHaveCount(5);

    auth()->logout();
    $login = $this->get('/login')->assertOk()->assertSee('Mod demo: log masuk sebagai');
    foreach (DemoGenerator::ACCOUNTS as [$label, $email]) {
        $login->assertSee($label)->assertSee($email);
    }

    $this->withSession(['_token' => 'demo'])->post(route('login.store'), ['_token' => 'demo', 'email' => DemoGenerator::ACCOUNTS['hr'][1], 'password' => 'password'])
        ->assertRedirect();
    $this->assertAuthenticated();
    auth()->logout();

    // Demo mode off: no role buttons.
    $this->actingAs($admin)->withSession(['_token' => 'demo'])->post(route('simulation.demo-mode'), ['_token' => 'demo']);
    auth()->logout();
    $this->get('/login')->assertDontSee('Mod demo: log masuk sebagai');

    // Not for HR, and not outside local.
    $this->actingAs(User::factory()->hr()->create())->withSession(['_token' => 'demo'])->post(route('simulation.demo-mode'), ['_token' => 'demo'])->assertForbidden();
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
