<?php

use Laravel\Fortify\Features;

test('public registration is disabled in Fortify', function () {
    expect(Features::enabled(Features::registration()))->toBeFalse();
});

test('guests cannot create an account through public registration', function () {
    $email = 'test@example.com';

    $this->post('/register', [
        'name' => 'John Doe',
        'email' => $email,
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => $email]);
});
