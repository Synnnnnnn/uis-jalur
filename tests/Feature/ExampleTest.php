<?php

use App\Models\User;

test('the home page sends guests to the login page', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('the home page sends signed-in staff to their dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertRedirect(route('dashboard'));
});

test('the login page follows the e-LNPT design', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Selamat datang')
        ->assertSee('Kecemerlangan.')
        ->assertDontSee('Laravel has an incredibly rich ecosystem');
});
