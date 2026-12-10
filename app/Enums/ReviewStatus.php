<?php

namespace App\Enums;

enum ReviewStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Sah',
            self::Invalid => 'Tidak sah',
        };
    }
}
