<?php

namespace Database\Seeders;

use App\Models\Component;
use App\Models\ImportMapping;
use Illuminate\Database\Seeder;

/**
 * The crosswalk from the 2019 LNPT rubric to TERAS + JALUR (2026), used by lnpt:import-2019.
 *
 * Rule keys:
 *  - fields:        CSV column => data key in the new component, e.g. {"hours": "hours"}
 *  - set:           default data values used when the CSV leaves them empty
 *  - when_jalur:    only use this row for these jalur
 *  - unless_jalur:  skip this row for these jalur
 *  - evidence_only: fixed-criteria components (I-C, V-A): keep the 2019 item as evidence for the
 *                   evaluator instead of creating a record
 *
 * 2019 items with no row here (A-II-1.1B student/subject counts, A-II-2.5 initiative) have no
 * place in the new rubric; the import counts them as "2019 only".
 *
 * Where the 2019 rubric conflicts with Pekeliling Bil. 1/2024, the 2024 circular wins (agreed).
 * Safe to run again.
 */
class Lnpt2019MappingSeeder extends Seeder
{
    public const SOURCE = 'lnpt_2019';

    /** 2019 item code => human label (also used by the guide and the report). */
    public const ITEMS = [
        'A-I-1' => 'Kegiatan luar tugas / khidmat ummah',
        'A-I-2' => 'Khidmat pelajar',
        'A-II-1.1' => 'Jam mengajar',
        'A-II-1.1B' => 'Bilangan pelajar / subjek',
        'A-II-1.2' => 'Ketepatan masa tugasan PdP',
        'A-II-1.3' => 'Komitmen jabatan (mesyuarat, jawatankuasa)',
        'A-II-2.1' => 'Penyeliaan',
        'A-II-2.2' => 'Persidangan',
        'A-II-2.3' => 'Penerbitan',
        'A-II-2.4' => 'Geran penyelidikan',
        'A-II-2.5' => 'Usaha dan inisiatif',
        'B' => 'Tugas pentadbiran (Mod C)',
        'C' => 'Sahsiah',
    ];

    /** [2019 item, component code, relation, rule, notes] */
    public const MAPPINGS = [
        ['A-I-1', 'J4-C', 'partial', ['fields' => ['role' => 'role', 'category' => 'category'], 'when_jalur' => ['J4']], 'Khidmat ummah sebagai jalur bagi pensyarah J4.'],
        ['A-I-1', 'V-B', 'partial', ['fields' => ['role' => 'role', 'category' => 'category'], 'unless_jalur' => ['J4']], 'Sumbangan institusi/kepakaran bagi jalur lain.'],
        ['A-I-2', 'II-C', 'different_scoring', ['fields' => ['role' => 'role', 'category' => 'category']], 'Matriks bilangan × peringkat (2019) menjadi skor rubrik 1–5.'],
        ['A-II-1.1', 'I-A', 'different_scoring', ['fields' => ['hours' => 'hours']], '5/3/1 ikut julat mod (2019) menjadi % sasaran individu (2026).'],
        ['A-II-1.2', 'I-C', 'partial', ['evidence_only' => true], 'Ketepatan masa menjadi bukti pematuhan PdP; penilai memberi skor.'],
        ['A-II-1.3', 'V-B', 'partial', ['fields' => ['role' => 'role', 'category' => 'category']], 'Peranan jawatankuasa sebagai sumbangan institusi.'],
        ['A-II-2.1', 'II-A', 'different_scoring', ['fields' => ['level' => 'level', 'role' => 'role']], 'Mata 2019 menjadi unit beban penyeliaan (UBP) ikut gred.'],
        ['A-II-2.2', 'III-B', 'partial', ['fields' => ['category' => 'category'], 'set' => ['category' => 'Pembentangan persidangan']], 'Pembentangan dikira sebagai output akademik.'],
        ['A-II-2.3', 'III-B', 'same', ['fields' => ['category' => 'category'], 'set' => ['category' => 'Penerbitan']], 'Penerbitan sebagai output akademik.'],
        ['A-II-2.3', 'III-C', 'different_scoring', ['fields' => ['index' => 'index', 'role' => 'role']], 'Kualiti ikut indeks (Scopus/WoS = 2 unit, MyCite = 1).'],
        ['A-II-2.4', 'III-A', 'different_scoring', ['fields' => ['role' => 'role']], 'Mata per geran (2019) menjadi skor peranan Ketua/Ahli.'],
        ['B', 'J3-A', 'partial', ['fields' => ['role' => 'role', 'category' => 'category'], 'when_jalur' => ['J3']], 'Bahagian B (Mod C) menjadi Jalur 3 Kepimpinan.'],
        ['B', 'V-B', 'partial', ['fields' => ['role' => 'role', 'category' => 'category'], 'unless_jalur' => ['J3']], 'Tugas pentadbiran bagi pensyarah bukan J3.'],
        ['C', 'V-A', 'partial', ['evidence_only' => true], 'Sahsiah (1–10) menjadi kriteria profesionalisme; penilai memberi skor.'],
    ];

    public function run(): void
    {
        $components = Component::where('scheme', ComponentSeeder::SCHEME)->pluck('id', 'code');

        foreach (self::MAPPINGS as [$item, $code, $relation, $rule, $notes]) {
            ImportMapping::updateOrCreate(
                ['source_system' => self::SOURCE, 'source_item' => $item, 'component_id' => $components[$code]],
                ['relation' => $relation, 'rule' => $rule, 'notes' => $notes],
            );
        }
    }
}
