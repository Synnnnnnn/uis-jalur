<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Lifecycle of one evaluation: PYD fills -> PP1 -> PP2 -> admin publishes.
 */
enum EvaluationStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';          // PYD is filling in
    case Submitted = 'submitted';  // waiting for PP1
    case Pp1Done = 'pp1_done';     // waiting for PP2
    case Pp2Done = 'pp2_done';     // waiting for admin to publish
    case Published = 'published';  // PYD can see the result

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Submitted => 'Menunggu PP1',
            self::Pp1Done => 'Menunggu PP2',
            self::Pp2Done => 'Menunggu penerbitan',
            self::Published => 'Diterbitkan',
        };
    }

    /** The PYD may only edit records while the evaluation is a draft. */
    public function isEditableByPyd(): bool
    {
        return $this === self::Draft;
    }

    /** Used by Filament for select options and badges. */
    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted, self::Pp1Done => 'warning',
            self::Pp2Done => 'info',
            self::Published => 'success',
        };
    }
}
