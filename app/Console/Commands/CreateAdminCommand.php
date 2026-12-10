<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * php artisan lnpt:create-admin admin@uis.edu.my --name="Pentadbir LNPT"
 * php artisan lnpt:create-admin hr@uis.edu.my --name="Pegawai HR" --hr --generate
 *
 * The way to create the first admin (or an HR officer) on a real server, instead of the
 * development seeder's admin@example.com / "password". The password is typed (hidden) or
 * generated and shown once, and must pass the production password rules.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'lnpt:create-admin
        {email : Email address used to sign in}
        {--name= : Full name (asked for if left out)}
        {--hr : Create an HR officer instead of a system admin}
        {--generate : Generate a strong password and show it once, instead of typing one}';

    protected $description = 'Create an admin or HR account with a strong password (use this on a real server)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) ($this->option('name') ?: $this->ask('Full name')));
        $role = $this->option('hr') ? Role::Hr : Role::Admin;

        if ($this->option('generate')) {
            $password = Str::password(20);
        } else {
            $password = (string) $this->secret('Password (hidden)');

            if ($password !== (string) $this->secret('Type the password again')) {
                $this->error('The passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', Rule::unique('users', 'email')],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password, 'is_active' => true]);
        $user->role = $role;                 // not mass assignable on purpose
        $user->email_verified_at = now();
        $user->save();

        AuditLog::record('staff.admin_created', $user, ['role' => $role->value, 'via' => 'console']);

        $this->info("{$role->getLabel()} account created for {$email}.");

        if ($this->option('generate')) {
            $this->newLine();
            $this->warn('Password (shown once, store it in a password manager now):');
            $this->line($password);
        }

        $this->line('Ask them to turn on two-factor authentication under Settings after signing in.');

        return self::SUCCESS;
    }
}
