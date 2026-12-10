<?php

namespace App\Enums;

enum ReviewStage: string
{
    case Pp1 = 'pp1';
    case Pp2 = 'pp2';
    case Admin = 'admin'; // only for component-level decisions such as bonus approval

    public function label(): string
    {
        return match ($this) {
            self::Pp1 => 'Pegawai Penilai Pertama (PP1)',
            self::Pp2 => 'Pegawai Penilai Kedua (PP2)',
            self::Admin => 'Pentadbir',
        };
    }
}
