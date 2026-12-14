<?php

use App\Models\User;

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

it('makes the 300-user simulation accessible only in the local admin panel', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/cycles/create')->assertOk()->assertSee('/admin/demo')->assertSee('Live');
    $this->get('/admin/demo')->assertOk()->assertSee('300 pengguna simulasi aktif');

    $this->app->detectEnvironment(fn () => 'production');

    $this->get('/admin/demo')->assertForbidden();
});
