<?php

namespace App\Enums;

/**
 * Where a record came from. Integrations write the same records table as manual entry,
 * so swapping a CSV stand-in for a real API changes nothing else in the system.
 */
enum RecordSource: string
{
    case Manual = 'manual';
    case Hr = 'hr';
    case Sp3 = 'sp3';
    case Rms = 'rms';
    case Import2019 = 'import_2019';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Diisi oleh PYD',
            self::Hr => 'Sistem HR',
            self::Sp3 => 'SP3',
            self::Rms => 'RMS',
            self::Import2019 => 'Import LNPT 2019',
        };
    }
}
