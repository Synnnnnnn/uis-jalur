<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Staff positions for the "Jawatan" dropdown. Stored as plain text in users.position (the
 * staff import writes the same values), so the value is the Malay name itself.
 *
 * The leadership posts decide the evaluator chain (see App\Support\EvaluatorChain):
 *   lecturer        -> PP1 Ketua Jabatan, PP2 Dekan
 *   Ketua Jabatan   -> PP1 Dekan,         PP2 Timbalan Naib Canselor
 *   Dekan           -> PP1 TNC,           PP2 Naib Canselor
 */
enum Position: string implements HasLabel
{
    case Pensyarah = 'Pensyarah';
    case KetuaProgram = 'Ketua Program';
    case KetuaJabatan = 'Ketua Jabatan';
    case TimbalanDekan = 'Timbalan Dekan';
    case Dekan = 'Dekan';
    case TimbalanNaibCanselor = 'Timbalan Naib Canselor';
    case NaibCanselor = 'Naib Canselor';
    case PegawaiHr = 'Pegawai Sumber Manusia';
    case PentadbirSistem = 'Pentadbir sistem';

    public function getLabel(): string
    {
        return $this->value;
    }

    /** Posts that act as evaluators in the chain (never picked as ordinary demo lecturers). */
    public static function leadership(): array
    {
        return [self::KetuaJabatan, self::Dekan, self::TimbalanNaibCanselor, self::NaibCanselor];
    }
}
