<?php

/*
|--------------------------------------------------------------------------
| LNPT TERAS + JALUR (2026) rubric constants
|--------------------------------------------------------------------------
| Generated from the prototype's config.json (LNPT_UIS). Per-component rules
| (weights, fields, rubric text) live in the `components` table instead; see
| ComponentSeeder. Values here are shared lookups used by the scoring engine.
|
| Several rules are still unconfirmed by the stakeholder (see the prototype's
| BACA_DAHULU.txt, section 4). Change numbers here, not in code.
*/

return [
    'scheme' => 'teras_jalur_2026',

    // Final mark = TERAS + JALUR + approved bonus, never above this (decided Dec 2026, pending the
    // stakeholder's bonus rules): bonus fills the gap up to 100 but cannot take the mark past it.
    'final_mark_cap' => 100,

    // Fictional sample data (SampleFacultySeeder, DemoEvaluationSeeder). On a production
    // server the sample accounts get this password (12+ characters) instead of "password".
    'demo' => [
        'password' => env('LNPT_DEMO_PASSWORD'),
    ],
    'grades' => ['DK41', 'DK45', 'DK52', 'DK54', 'JUSA'],
    'groups' => [
        'I' => 'Pengajaran dan Pembelajaran',
        'II' => 'Penyeliaan dan Pembangunan Pelajar',
        'III' => 'Penyelidikan dan Penerbitan',
        'IV' => 'Pembangunan Profesional dan Latihan',
        'V' => 'Profesionalisme, Kualiti Peribadi dan Sumbangan Institusi',
        'J1' => 'Jalur 1',
        'J2' => 'Jalur 2',
        'J3' => 'Jalur 3',
        'J4' => 'Jalur 4',
        'B' => 'Bonus',
    ],
    'jalur' => [
        'J1' => 'Pengajaran & Pembelajaran',
        'J2' => 'Penyelidikan & Penerbitan',
        'J3' => 'Kepimpinan & Pengurusan',
        'J4' => 'Industri, Profesional & Khidmat Masyarakat',
    ],
    'teaching_target_range' => [
        'J1' => [
            'min' => 30,
            'max' => 36,
        ],
        'J2' => [
            'min' => 24,
            'max' => 30,
        ],
        'J3' => [
            'min' => 12,
            'max' => 24,
        ],
        'J4' => [
            'min' => 24,
            'max' => 30,
        ],
    ],
    'supervision_units' => [
        'PhD' => [
            'utama' => 3,
            'bersama' => 2,
        ],
        'Sarjana (Penyelidikan)' => [
            'utama' => 2,
            'bersama' => 1.5,
        ],
        'Sarjana (Campuran)' => [
            'utama' => 1.5,
            'bersama' => 1,
        ],
        'Sarjana (Kerja Kursus)' => [
            'utama' => 1,
            'bersama' => 0.5,
        ],
        'Projek Tahun Akhir' => [
            'utama' => 1,
            'bersama' => 0.5,
        ],
        'Latihan Industri' => [
            'utama' => 0.5,
            'bersama' => 0.3,
        ],
        'Praktikum' => [
            'utama' => 1.5,
            'bersama' => 1,
        ],
        'Program Khidmat Ummah / Latihan Bina Insan' => [
            'utama' => 1,
            'bersama' => 0.5,
        ],
    ],
    'targets' => [
        'ubp' => [
            'DK41' => 2,
            'DK45' => 4,
            'DK52' => 6,
            'DK54' => 8,
            'JUSA' => 8,
        ],
        'output' => [
            'DK41' => 1,
            'DK45' => 2,
            'DK52' => 3,
            'DK54' => 4,
            'JUSA' => 5,
        ],
        'pubquality' => [
            'DK41' => 1,
            'DK45' => 1,
            'DK52' => 2,
            'DK54' => 3,
            'JUSA' => 4,
        ],
        'grant' => [
            'DK41' => 1,
            'DK45' => 2,
            'DK52' => 3,
            'DK54' => 4,
            'JUSA' => 5,
        ],
        'pubcount' => [
            'DK41' => 1,
            'DK45' => 2,
            'DK52' => 2,
            'DK54' => 3,
            'JUSA' => 4,
        ],
        'pubindex' => [
            'DK41' => [
                'mycite' => 1,
                'high' => 0,
            ],
            'DK45' => [
                'mycite' => 2,
                'high' => 0,
            ],
            'DK52' => [
                'mycite' => 2,
                'high' => 0,
            ],
            'DK54' => [
                'mycite' => 2,
                'high' => 1,
            ],
            'JUSA' => [
                'mycite' => 2,
                'high' => 2,
            ],
        ],
        'impact_a' => [
            'DK41' => '1',
            'DK45' => '1',
            'DK52' => '2',
            'DK54' => '2–3',
            'JUSA' => '4–5',
        ],
        'impact_b' => [
            'DK41' => '1',
            'DK45' => '2',
            'DK52' => '3',
            'DK54' => '4',
            'JUSA' => '5',
        ],
    ],
    'cpd_hours_target' => 40,
    'impact_paths' => [
        'A' => [
            '1' => 'Individu atau kumpulan sasaran — Hasil penyelidikan memberikan manfaat atau digunakan oleh individu atau kumpulan sasaran tertentu. — Laporan penggunaan, maklum balas pengguna, bahan atau panduan yang digunakan.',
            '2' => 'Komuniti — Hasil penyelidikan memberikan manfaat atau digunakan oleh komuniti, kumpulan masyarakat atau organisasi komuniti. — Laporan program, pengesahan komuniti, rekod penggunaan atau laporan impak.',
            '3' => 'Organisasi, institusi atau agensi di peringkat negeri — Hasil penyelidikan digunakan atau diterima pakai oleh organisasi, institusi atau agensi yang menunjukkan impak pada peringkat negeri. — Surat pengesahan penggunaan, laporan pelaksanaan, dokumen penerimaan pakai.',
            '4' => 'Peringkat nasional — Hasil penyelidikan digunakan atau diterima pakai oleh agensi, kementerian, institusi, organisasi atau pihak berkepentingan di peringkat nasional. — Surat penerimaan pakai, laporan pelaksanaan nasional, dokumen rasmi atau laporan impak.',
            '5' => 'Peringkat antarabangsa — Hasil penyelidikan digunakan, diterima pakai atau memberikan manfaat merentas negara, atau memperoleh bukti penggunaan dan impak yang signifikan di peringkat antarabangsa. — Pengesahan penggunaan antarabangsa, laporan kerjasama, dokumen penerimaan pakai atau laporan impak merentas negara.',
        ],
        'B' => [
            '1' => 'Penemuan awal — Menghasilkan dapatan, idea, kerangka, pendekatan atau konsep penyelidikan yang mempunyai rasional dan sumbangan yang dapat dikenal pasti. — Laporan penyelidikan, analisis dapatan, kerangka konsep atau dokumentasi idea.',
            '2' => 'Pembangunan hasil penyelidikan — Menghasilkan model, kaedah, reka bentuk, instrumen, algoritma, set data, prototaip atau produk penyelidikan yang boleh dikenal pasti dan didokumentasikan. — Dokumentasi model, instrumen, algoritma, prototaip, produk atau set data.',
            '3' => 'Pengesahan dan pengujian — Hasil penyelidikan telah diuji atau disahkan menggunakan kaedah yang sesuai, dengan bukti prestasi, kesahan, kebolehgunaan atau ketepatan yang relevan. — Laporan eksperimen, keputusan pengujian, pengesahan pakar, penilaian prestasi atau laporan validasi.',
            '4' => 'Pengesahan lanjutan dan sumbangan signifikan — Hasil penyelidikan menunjukkan sumbangan yang signifikan serta disokong oleh pengesahan bebas, penilaian profesional atau pengiktirafan yang relevan dengan bidang. — Laporan pengesahan bebas, penilaian teknikal, bukti perlindungan harta intelek bersama bukti sumbangan, atau pengiktirafan profesional yang berkaitan.',
            '5' => 'Kecemerlangan hasil penyelidikan — Hasil penyelidikan menunjukkan sumbangan ilmiah, teknikal atau inovatif yang luar biasa, disokong oleh bukti kukuh tentang kebaharuan, pencapaian, pengesahan bebas atau pengiktirafan yang signifikan. — Penilaian pakar bebas, pengesahan teknikal yang kukuh, pengiktirafan berprestij yang relevan atau bukti sumbangan luar biasa kepada bidang.',
        ],
    ],
];
