<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Jalur: string implements HasLabel
{
    case J1 = 'J1';
    case J2 = 'J2';
    case J3 = 'J3';
    case J4 = 'J4';

    public function label(): string
    {
        return match ($this) {
            self::J1 => 'Pengajaran & Pembelajaran',
            self::J2 => 'Penyelidikan & Penerbitan',
            self::J3 => 'Kepimpinan & Pengurusan',
            self::J4 => 'Industri, Profesional & Khidmat Masyarakat',
        };
    }

    /** Allowed I-A teaching-hours target range for this jalur, from config/lnpt.php. */
    public function teachingTargetRange(): array
    {
        return config("lnpt.teaching_target_range.{$this->value}");
    }

    /** Used by Filament for select options and badges: "J1 · Pengajaran & Pembelajaran". */
    public function getLabel(): string
    {
        return "{$this->value} · {$this->label()}";
    }
}
