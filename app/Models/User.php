<?php

namespace App\Models;

use App\Enums\Grade;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $staff_no
 * @property int|null $faculty_id
 * @property int|null $department_id
 * @property Grade|null $grade
 * @property string|null $position
 * @property Role $role
 * @property bool $is_active
 *
 * Every user is a staff member. PYD / PP1 / PP2 are decided per evaluation, not here.
 * role is deliberately NOT fillable: set it explicitly ($user->role = Role::Hr) so a form or
 * import can never grant HR or admin by accident (mass-assignment).
 */
#[Fillable(['name', 'email', 'password', 'staff_no', 'faculty_id', 'department_id', 'grade', 'position', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** New users are ordinary staff until HR or an admin says otherwise. */
    protected $attributes = [
        'role' => 'staff',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'grade' => Grade::class,
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only active HR and admins may open the Filament panel (/admin).
     * Without this, every logged-in user could open it while APP_ENV=local.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->managesLnpt();
    }

    public function isAdmin(): bool
    {
        return $this->is_active && $this->role === Role::Admin;
    }

    /** HR work (admin included): cycles, tagging, marks, publishing. */
    public function managesLnpt(): bool
    {
        return $this->is_active && ($this->role ?? Role::Staff)->managesLnpt();
    }

    /** Where this user lands after logging in. */
    public function homeUrl(): string
    {
        return $this->managesLnpt() ? url('/admin') : route('dashboard');
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The user's own LNPT, one per cycle. @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'user_id');
    }

    /** Evaluations where this user is PP1. @return HasMany<Evaluation, $this> */
    public function evaluationsAsPp1(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'pp1_id');
    }

    /** Evaluations where this user is PP2. @return HasMany<Evaluation, $this> */
    public function evaluationsAsPp2(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'pp2_id');
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
