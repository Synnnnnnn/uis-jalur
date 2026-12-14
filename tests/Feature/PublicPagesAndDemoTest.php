<?php

use App\Filament\Pages\Demo;
use App\Models\User;
use Livewire\Livewire;

it('exposes the terms and privacy links and documents to guests', function () {
    $this->get('/login')->assertOk()
        ->assertSee(route('terms'))
        ->assertSee(route('privacy'));

    $this->get('/terms')->assertOk()->assertSee('Terma dan Syarat')->assertSee('Terms and Conditions');
    $this->get('/privacy')->assertOk()->assertSee('Dasar Privasi')->assertSee('Privacy Policy');
});

it('serves crawler metadata using the configured public origin', function () {
    config(['app.url' => 'https://uis.example.test']);

    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Disallow: /admin')
        ->assertSee('Sitemap: https://uis.example.test/sitemap.xml');

    $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('https://uis.example.test/terms')
        ->assertSee('https://uis.example.test/privacy')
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
