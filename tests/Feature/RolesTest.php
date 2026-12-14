<?php

use App\Enums\Role;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\TestCase;

/*
| System roles: staff (e-LNPT pages), HR (Filament: cycles, tagging, marks) and admin
| (everything HR does, plus roles). PYD / PP1 / PP2 are per evaluation and not tested here.
*/

function login(TestCase $test, User $user, array $session = [])
{
    return $test->withSession($session)->post('/login', ['email' => $user->email, 'password' => 'password']);
}

it('lets HR and admins into the panel, and keeps staff and inactive accounts out', function () {
    $this->actingAs(User::factory()->hr()->create())->get('/admin')->assertRedirect('/admin/cycles/create');
    $this->get('/admin/cycles/create')->assertOk();

    $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertRedirect('/admin/cycles/create');
    $this->get('/admin/cycles/create')->assertOk();

    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    $this->actingAs(User::factory()->hr()->create(['is_active' => false]))->get('/admin')->assertForbidden();
});

it('sends HR and admins to the panel after login, and everyone else to the dashboard', function () {
    login($this, User::factory()->admin()->create())->assertRedirect(url('/admin'));
    auth()->logout();

    login($this, User::factory()->hr()->create())->assertRedirect(url('/admin'));
    auth()->logout();

    login($this, User::factory()->create())->assertRedirect(route('dashboard'));
});

it('sends HR and admins from the staff dashboard to the panel', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertRedirect(url('/admin'));
    $this->actingAs(User::factory()->hr()->create())->get(route('dashboard'))->assertRedirect(url('/admin'));

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
});

it('still returns to the page the user asked for, unless it is a panel they cannot use', function () {
    $lecturer = User::factory()->create();
    login($this, $lecturer, ['url.intended' => url('/admin/cycles')])->assertRedirect(route('dashboard'));
    auth()->logout();

    $hr = User::factory()->hr()->create();
    login($this, $hr, ['url.intended' => url('/admin/cycles')])->assertRedirect(url('/admin/cycles'));
});

it('lets only an admin change roles, never their own, and logs the change', function () {
    $admin = User::factory()->admin()->create();
    $lecturer = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test(ListStaff::class)
        ->assertActionHidden(TestAction::make('changeRole')->table($admin))
        ->callAction(TestAction::make('changeRole')->table($lecturer), data: ['role' => Role::Hr->value])
        ->assertHasNoActionErrors();

    expect($lecturer->fresh()->role)->toBe(Role::Hr)
        ->and(AuditLog::where('action', 'staff.role_changed')->sole()->properties)->toBe(['from' => 'staff', 'to' => 'hr']);

    // HR can use the panel but cannot hand out roles.
    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ListStaff::class)->assertActionHidden(TestAction::make('changeRole')->table($lecturer));
});

it('never grants a role through mass assignment', function () {
    $user = User::create([
        'name' => 'Cubaan', 'email' => 'cubaan@example.test', 'password' => 'password', 'role' => 'admin',
    ]);

    expect($user->fresh()->role)->toBe(Role::Staff);
});
