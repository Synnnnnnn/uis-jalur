<?php

namespace App\Support;

use App\Models\User;
use RuntimeException;

/**
 * Rules for the fictional sample data (SampleFacultySeeder + DemoEvaluationSeeder).
 *
 * Sample staff are recognised by their email domain (".test" is reserved and never delivers
 * mail). On a real server the demo seeders only ever touch these accounts, never imported
 * staff, and use LNPT_DEMO_PASSWORD instead of the local "password".
 */
final class DemoData
{
    public const EMAIL_DOMAIN = 'sampel.uis.test';

    public static function isSample(?User $user): bool
    {
        return $user !== null && str_ends_with((string) $user->email, '@'.self::EMAIL_DOMAIN);
    }

    /**
     * Password for sample accounts: "password" locally; on a production server the value of
     * LNPT_DEMO_PASSWORD (at least 12 characters), so a public demo never has a guessable login.
     */
    public static function password(): string
    {
        if (! app()->isProduction()) {
            return 'password';
        }

        $password = (string) config('lnpt.demo.password');

        if (mb_strlen($password) < 12) {
            throw new RuntimeException('Set LNPT_DEMO_PASSWORD (12+ characters) in app.env before seeding sample data in production.');
        }

        return $password;
    }
}
