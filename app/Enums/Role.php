<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * A user's system role: what they do in the system as a whole.
 *
 * PYD / PP1 / PP2 are NOT roles: they are decided per evaluation (Evaluation::stageFor),
 * because the same person can be PYD on their own LNPT and PP1 on someone else's.
 *
 * Admin includes everything HR can do (for now the admin also acts as HR).
 */
enum Role: string implements HasColor, HasLabel
{
    case Staff = 'staff'; // lecturers and evaluators: the e-LNPT pages
    case Hr = 'hr';       // runs cycles: tagging, opening, marks, publishing (Filament)
    case Admin = 'admin'; // runs the system: everything HR does, plus data, integrations, logs, roles

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Kakitangan',
            self::Hr => 'HR',
            self::Admin => 'Pentadbir',
        };
    }

    /** HR work: the admin panel, cycles, tagging, marks, publishing. */
    public function managesLnpt(): bool
    {
        return $this === self::Hr || $this === self::Admin;
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Staff => 'gray',
            self::Hr => 'info',
            self::Admin => 'danger',
        };
    }
}
