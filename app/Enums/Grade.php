<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Academic grades used by the TERAS + JALUR weight tables.
 * Order matters: it matches the column order of the original weight tables.
 */
enum Grade: string implements HasLabel
{
    case DK41 = 'DK41';
    case DK45 = 'DK45';
    case DK52 = 'DK52';
    case DK54 = 'DK54';
    case JUSA = 'JUSA';

    public function label(): string
    {
        return match ($this) {
            self::DK41 => 'DK41 (Pensyarah Muda)',
            self::DK45 => 'DK45 (Pensyarah)',
            self::DK52 => 'DK52 (Pensyarah Kanan)',
            self::DK54 => 'DK54 (Profesor Madya)',
            self::JUSA => 'JUSA (Profesor)',
        };
    }

    /** Used by Filament for select options and badges. */
    public function getLabel(): string
    {
        return $this->label();
    }
}
