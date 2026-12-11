<?php

/*
|--------------------------------------------------------------------------
| Dummy LNPT data for local testing and demos (DemoEvaluationSeeder)
|--------------------------------------------------------------------------
| One profile per lecturer. The seeder gives every lecturer who has a grade (except the Dekan,
| who gets an empty LNPT to fill by hand, and university leadership) one profile:
|   position  the profile goes to the holder of that post (e.g. your Ketua Jabatan);
|   grade     otherwise to a lecturer of that grade;
|   then any profile left goes to anyone left, in staff order.
|
| reviewed:  none (draft) | submitted (waiting for PP1) | pp1 (waiting for PP2) | pp2 (both done)
|
| records:   component code => list of activities. 'title', 'session' and 'evidence' go to their
|            own columns; 'source' says where it came from (manual, sp3, rms, hr); every other key
|            goes to records.data (hours, role, index, level ...).
|            I-C and V-A (fixed criteria): the list is the evidence for each criterion.
|            In titles, {course1} .. {course4} become courses from the lecturer's faculty (the
|            imported SP3 course list), different for each lecturer. Sessions 'I' / 'II' become
|            the real semester 1 / semester 2 codes of the cycle (e.g. 261 / 262) when loaded.
| scores:    1..5 that PP1 gives, in the same order as the records being scored (II-B scores
|            II-A's records, IV-B scores IV-A's). Anything not listed gets default_score.
| pp2:       where PP2 gives a different score from PP1: code => [position => score].
| rejected:  records marked "Tidak sah": code => [position => reason].
| overall:   one overall 1..5 score (J2-A2 impact).
|
| Titles are made up. A title used in TERAS must not be reused in JALUR (the submit check
| treats that as double counting), so JALUR records are always separate achievements.
*/

return [
    'kuat' => [
        'label' => 'Kuat',
        'grade' => 'DK45',
        'jalur' => 'J2',
        'impact_path' => 'A',
        'reviewed' => 'pp2',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 12],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 14],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.5, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'II', 'kind' => 'Pencerapan PdP', 'value' => 4.2],
            ],
            'I-C' => [
                ['evidence' => 'Laporan CQI kursus semester lepas'],
                ['evidence' => 'Fail kursus lengkap, dihantar tepat masa'],
                ['evidence' => 'Rancangan pengajaran dan rekod penilaian'],
                ['evidence' => 'Penambahbaikan tugasan berdasarkan maklum balas pelajar'],
            ],
            'II-A' => [
                ['title' => 'Pelajar Sarjana (Penyelidikan): pengesanan pencerobohan rangkaian', 'level' => 'Sarjana (Penyelidikan)', 'role' => 'Bersama'],
                ['title' => 'Projek Tahun Akhir: sistem tempahan makmal', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: aplikasi kehadiran berasaskan kod QR', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'II-C' => [
                ['title' => 'Penasihat Kelab Komputer', 'role' => 'Penasihat', 'category' => 'Kelab', 'date' => '2026'],
            ],
            'III-A' => [
                ['title' => 'Geran dalaman UIS: analitik data pelajar', 'category' => 'Geran dalaman', 'role' => 'Ketua', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'FRGS: keselamatan aplikasi web', 'category' => 'Geran kebangsaan', 'role' => 'Ahli', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Artikel jurnal: pengesanan anomali log pelayan', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Kertas persidangan: chatbot fakulti', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: pengesanan anomali log pelayan', 'index' => 'Scopus', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Keselamatan Laravel', 'hours' => 16, 'organizer' => 'BTM', 'category' => 'Teknikal', 'date' => '2026'],
                ['title' => 'Bengkel OBE', 'hours' => 8, 'organizer' => 'Pusat Kualiti', 'category' => 'PdP', 'date' => '2026'],
                ['title' => 'Kursus Penyeliaan Pascasiswazah', 'hours' => 14, 'organizer' => 'IPS', 'category' => 'Penyeliaan', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Setiausaha Jawatankuasa Kurikulum', 'role' => 'Setiausaha', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'V-C' => [
                ['title' => 'Ceramah kerjaya IT di sekolah', 'role' => 'Penceramah', 'category' => 'Outreach', 'date' => '2026'],
            ],
            'J2-A1' => [
                ['title' => 'Geran industri: sistem pemantauan makmal pintar', 'role' => 'Ketua', 'fund' => 'Industri', 'value' => 30000, 'date' => '2026', 'source' => 'rms'],
                ['title' => 'PPRN: analitik pembelajaran dalam talian', 'role' => 'Ahli', 'fund' => 'KPT', 'value' => 60000, 'date' => '2026', 'source' => 'rms'],
            ],
            'J2-A2' => [
                ['title' => 'Papan pemuka analitik digunakan oleh Jabatan Akademik', 'category' => 'Penggunaan', 'date' => '2026', 'scope' => 'Institusi'],
            ],
            'J2-B1' => [
                ['title' => 'Artikel jurnal: model ramalan keciciran pelajar', 'index' => 'Scopus', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Artikel jurnal: kebolehgunaan aplikasi mudah alih kampus', 'index' => 'MyCite', 'role' => 'Penulis bersama', 'date' => '2026', 'source' => 'rms'],
            ],
        ],
        'scores' => [
            'I-C' => [4, 4, 5, 4],
            'II-B' => [4, 4, 5],
            'II-C' => [4],
            'IV-B' => [4, 4, 3],
            'V-A' => [5, 4, 4, 5, 4],
            'V-B' => [4],
            'V-C' => [3],
        ],
        'pp2' => [
            'V-B' => [0 => 5],
            'I-C' => [3 => 3],
        ],
        'overall' => ['J2-A2' => 3],
    ],

    'sederhana' => [
        'label' => 'Sederhana',
        'grade' => 'DK45',
        'jalur' => 'J1',
        'reviewed' => 'pp1',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 10],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 10],
                ['title' => '{course3}', 'session' => 'II', 'hours' => 8],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.0, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'I', 'kind' => 'Pencerapan PdP', 'value' => 3.8],
            ],
            'I-C' => [[], [], [], []],
            'II-A' => [
                ['title' => 'Projek Tahun Akhir: laman web persatuan', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: sistem inventori makmal', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'III-A' => [
                ['title' => 'Geran dalaman UIS: e-pembelajaran', 'category' => 'Geran dalaman', 'role' => 'Ahli', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Artikel jurnal: gamifikasi kelas pengaturcaraan', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Bab buku: pengajaran dalam talian', 'category' => 'Bab buku', 'date' => '2026'],
            ],
            'III-C' => [
                // MyJurnal counts for III-C only at DK41, so this scores 0 for a DK45 lecturer.
                ['title' => 'Artikel jurnal: gamifikasi kelas pengaturcaraan', 'index' => 'MyJurnal', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Bengkel OBE', 'hours' => 8, 'organizer' => 'Pusat Kualiti', 'category' => 'PdP', 'date' => '2026'],
                ['title' => 'Kursus Pengajaran Digital', 'hours' => 12, 'organizer' => 'Pusat ODL', 'category' => 'PdP', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Ahli Jawatankuasa Peperiksaan', 'role' => 'Ahli', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'J1-A' => [
                ['title' => 'Pembelajaran berasaskan projek dalam {course1}', 'session' => 'I', 'role' => 'Pensyarah', 'category' => 'Pedagogi', 'scope' => 'Kursus'],
                ['title' => 'Modul latihan amali {course2}', 'session' => 'II', 'role' => 'Penyedia', 'category' => 'Bahan PdP', 'scope' => 'Kursus'],
                ['title' => 'Kelas tambahan pelajar berisiko', 'session' => 'II', 'role' => 'Penganjur', 'category' => 'Sokongan pelajar', 'scope' => 'Jabatan'],
            ],
            'J1-B' => [
                ['title' => 'Kuiz interaktif dalam Moodle', 'session' => 'I', 'role' => 'Pembangun', 'category' => 'Teknologi PdP', 'scope' => 'Kursus'],
            ],
            'J1-C' => [
                ['title' => 'Perkongsian amalan terbaik PdP di fakulti', 'session' => 'II', 'role' => 'Penceramah', 'category' => 'Perkongsian', 'scope' => 'Fakulti'],
            ],
        ],
        'scores' => [
            'I-C' => [4, 3, 4, 4],
            'II-B' => [3, 4],
            'IV-B' => [3, 3],
            'V-A' => [4, 4, 3, 4, 4],
            'V-B' => [3],
            'J1-A' => [4, 4, 3],
            'J1-B' => [4],
            'J1-C' => [3],
        ],
        'rejected' => [
            'III-B' => [1 => 'Bab buku belum diterbitkan; tiada bukti penerbitan.'],
        ],
    ],

    'baru' => [
        'label' => 'Baru (draf)',
        'grade' => 'DK45',
        'jalur' => 'J3',
        'reviewed' => 'none',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 6],
            ],
            'III-A' => [
                ['title' => 'Kertas cadangan geran dalaman', 'category' => 'Geran dalaman', 'role' => 'Proposal', 'date' => '2026'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: sistem tempahan bilik', 'index' => 'MyCite', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Kepimpinan Akademik', 'hours' => 8, 'organizer' => 'BSM', 'category' => 'Kepimpinan', 'date' => '2026'],
            ],
            'J3-A' => [
                ['title' => 'Penyelaras Makmal Komputer', 'role' => 'Penyelaras', 'category' => 'Pentadbiran', 'date' => '2026', 'scope' => 'Jabatan', 'source' => 'hr'],
            ],
        ],
    ],

    'ketua_jabatan' => [
        'label' => 'Ketua Jabatan',
        'position' => 'Ketua Jabatan',
        'jalur' => 'J3',
        'reviewed' => 'pp2',
        'default_score' => 4,
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 6],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 7],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.3, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Dekan', 'session' => 'II', 'kind' => 'Pencerapan PdP', 'value' => 4.0],
            ],
            'I-C' => [
                ['evidence' => 'Laporan pelaksanaan OBE jabatan'],
                ['evidence' => 'Fail kursus disemak dan disahkan'],
                ['evidence' => 'Dokumentasi PdP lengkap dalam Moodle'],
                ['evidence' => 'Pelan penambahbaikan kursus selepas audit dalaman'],
            ],
            'II-A' => [
                ['title' => 'Projek Tahun Akhir: sistem aduan kerosakan fasiliti', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Pelajar Sarjana (Kerja Kursus): projek pengurusan data', 'level' => 'Sarjana (Kerja Kursus)', 'role' => 'Utama'],
            ],
            'II-C' => [
                ['title' => 'Penasihat Persatuan Mahasiswa Komputeran', 'role' => 'Penasihat', 'category' => 'Persatuan', 'date' => '2026'],
            ],
            'III-A' => [
                ['title' => 'Geran dalaman UIS: kesediaan digital pensyarah', 'category' => 'Geran dalaman', 'role' => 'Ahli', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Kertas persidangan: tadbir urus data di IPTS', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: kesediaan digital pensyarah IPTS', 'index' => 'MyCite', 'role' => 'Penulis bersama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Kepimpinan Akademik Tahap 2', 'hours' => 16, 'organizer' => 'AKEPT', 'category' => 'Kepimpinan', 'date' => '2026'],
                ['title' => 'Bengkel Akreditasi Program MQA', 'hours' => 12, 'organizer' => 'Pusat Kualiti', 'category' => 'Kualiti', 'date' => '2026'],
                ['title' => 'Kursus Pengurusan Kewangan Jabatan', 'hours' => 8, 'organizer' => 'Bendahari', 'category' => 'Pengurusan', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Pengerusi Jawatankuasa Akreditasi Program', 'role' => 'Pengerusi', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'V-C' => [
                ['title' => 'Wakil fakulti di Hari Terbuka UIS', 'role' => 'Wakil', 'category' => 'Promosi', 'date' => '2026'],
            ],
            'J3-A' => [
                ['title' => 'Ketua Jabatan Komputeran (lantikan 2025–2027)', 'role' => 'Ketua Jabatan', 'category' => 'Lantikan pentadbiran', 'date' => '2026', 'scope' => 'Jabatan', 'source' => 'hr'],
                ['title' => 'Pengerusi mesyuarat jabatan bulanan', 'role' => 'Pengerusi', 'category' => 'Pengurusan', 'date' => '2026', 'scope' => 'Jabatan'],
                ['title' => 'Penyelaras audit dalaman program', 'role' => 'Penyelaras', 'category' => 'Kualiti', 'date' => '2026', 'scope' => 'Jabatan'],
                ['title' => 'Agihan beban tugas pensyarah jabatan', 'role' => 'Pengurus', 'category' => 'Pengurusan', 'date' => '2026', 'scope' => 'Jabatan'],
                ['title' => 'Pengerusi Jawatankuasa Penilaian Peperiksaan Jabatan', 'role' => 'Pengerusi', 'category' => 'Akademik', 'date' => '2026', 'scope' => 'Jabatan'],
            ],
            'J3-B' => [
                ['title' => 'Semakan kurikulum Diploma Sains Komputer', 'role' => 'Ketua projek', 'category' => 'Kurikulum', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Fail kursus digital untuk semua pensyarah jabatan', 'role' => 'Pemula', 'category' => 'Penambahbaikan proses', 'date' => '2026', 'scope' => 'Jabatan'],
                ['title' => 'Program peningkatan kadar lulus kursus pengaturcaraan', 'role' => 'Penyelaras', 'category' => 'Akademik', 'date' => '2026', 'scope' => 'Jabatan'],
            ],
        ],
        'scores' => [
            'I-C' => [5, 4, 4, 4],
            'V-A' => [5, 5, 4, 5, 4],
            'J3-A' => [5, 4, 4, 4, 4],
            'J3-B' => [5, 4, 4],
        ],
        'pp2' => [
            'J3-B' => [1 => 3], // TNC wants to see the digital files rolled out before giving 4
        ],
    ],

    'ketua_program' => [
        'label' => 'Ketua Program',
        'position' => 'Ketua Program',
        'jalur' => 'J3',
        'reviewed' => 'pp1',
        'default_score' => 4,
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 8],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 9],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course2}', 'session' => 'II', 'kind' => 'Penilaian pelajar', 'value' => 4.1, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'I', 'kind' => 'Pencerapan PdP', 'value' => 4.2],
            ],
            'I-C' => [
                ['evidence' => 'Laporan CQI program'],
                ['evidence' => 'Fail kursus lengkap'],
                ['evidence' => 'Rekod penilaian berterusan'],
                ['evidence' => 'Penambahbaikan rubrik projek'],
            ],
            'II-A' => [
                ['title' => 'Pelajar PhD: model pengesyoran kursus', 'level' => 'PhD', 'role' => 'Bersama'],
                ['title' => 'Pelajar Sarjana (Penyelidikan): klasifikasi imej daun padi', 'level' => 'Sarjana (Penyelidikan)', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: aplikasi jadual peperiksaan', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'III-A' => [
                ['title' => 'FRGS: model pengesyoran kursus berasaskan data', 'category' => 'Geran kebangsaan', 'role' => 'Ketua', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Artikel jurnal: sistem pengesyoran kursus', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Kertas persidangan: data pengambilan pelajar', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Bab buku: amalan terbaik pengurusan program', 'category' => 'Bab buku', 'date' => '2026'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: sistem pengesyoran kursus', 'index' => 'Scopus', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Bengkel Penulisan Dokumen Akreditasi', 'hours' => 14, 'organizer' => 'Pusat Kualiti', 'category' => 'Kualiti', 'date' => '2026'],
                ['title' => 'Kursus Analitik Data dengan Python', 'hours' => 21, 'organizer' => 'FMKK', 'category' => 'Teknikal', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Ahli Jawatankuasa Kurikulum Fakulti', 'role' => 'Ahli', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'J3-A' => [
                ['title' => 'Ketua Program Ijazah Sarjana Muda Sains Komputer', 'role' => 'Ketua Program', 'category' => 'Lantikan pentadbiran', 'date' => '2026', 'scope' => 'Program', 'source' => 'hr'],
                ['title' => 'Penyelaras Latihan Industri program', 'role' => 'Penyelaras', 'category' => 'Akademik', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Penyelaras pengambilan pelajar baharu', 'role' => 'Penyelaras', 'category' => 'Pengurusan', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Pengerusi mesyuarat penasihat akademik program', 'role' => 'Pengerusi', 'category' => 'Akademik', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Wakil program dalam Jawatankuasa Kualiti Fakulti', 'role' => 'Ahli', 'category' => 'Kualiti', 'date' => '2026', 'scope' => 'Fakulti'],
            ],
            'J3-B' => [
                ['title' => 'Laporan penilaian kendiri program (COPPA)', 'role' => 'Penyelaras', 'category' => 'Akreditasi', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Kaji selidik majikan graduan program', 'role' => 'Ketua projek', 'category' => 'Penambahbaikan', 'date' => '2026', 'scope' => 'Program'],
                ['title' => 'Papan pemuka prestasi pelajar program', 'role' => 'Pembangun', 'category' => 'Penambahbaikan proses', 'date' => '2026', 'scope' => 'Program'],
            ],
        ],
        'scores' => [
            'II-B' => [4, 5, 4],
            'J3-A' => [4, 4, 4, 5, 3],
            'J3-B' => [5, 4, 4],
        ],
    ],

    'pk_penyelidik' => [
        'label' => 'Pensyarah kanan penyelidik',
        'grade' => 'DK54',
        'jalur' => 'J2',
        'impact_path' => 'B',
        'reviewed' => 'submitted',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 12],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 12],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.4, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'II', 'kind' => 'Pencerapan PdP', 'value' => 4.3],
            ],
            'I-C' => [
                ['evidence' => 'Laporan CQI'],
                ['evidence' => 'Fail kursus lengkap'],
                ['evidence' => 'Rekod penilaian dalam Moodle'],
                ['evidence' => 'Tugasan berasaskan masalah sebenar industri'],
            ],
            'II-A' => [
                ['title' => 'Pelajar PhD: pengesanan serangan siber dengan pembelajaran mendalam', 'level' => 'PhD', 'role' => 'Utama'],
                ['title' => 'Pelajar PhD: pemprosesan bahasa Melayu untuk chatbot', 'level' => 'PhD', 'role' => 'Bersama'],
                ['title' => 'Pelajar Sarjana (Penyelidikan): IoT untuk pertanian bandar', 'level' => 'Sarjana (Penyelidikan)', 'role' => 'Utama'],
            ],
            'II-C' => [
                ['title' => 'Mentor pasukan pertandingan hackathon kebangsaan', 'role' => 'Mentor', 'category' => 'Pertandingan', 'date' => '2026'],
            ],
            'III-A' => [
                ['title' => 'FRGS: pengesanan serangan siber dengan pembelajaran mendalam', 'category' => 'Geran kebangsaan', 'role' => 'Ketua', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Geran dalaman UIS: korpus teks Melayu', 'category' => 'Geran dalaman', 'role' => 'Ahli', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Artikel jurnal: pengesanan pencerobohan dengan LSTM', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Artikel jurnal: korpus teks Melayu untuk analisis sentimen', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Kertas persidangan antarabangsa: keselamatan IoT', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Bab buku: kecerdasan buatan dalam pendidikan', 'category' => 'Bab buku', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: pengesanan pencerobohan dengan LSTM', 'index' => 'Scopus', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Artikel jurnal: korpus teks Melayu untuk analisis sentimen', 'index' => 'MyCite', 'role' => 'Penulis bersama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Penulisan Geran Kompetitif', 'hours' => 16, 'organizer' => 'RMC', 'category' => 'Penyelidikan', 'date' => '2026'],
                ['title' => 'Kursus Pembelajaran Mendalam (dalam talian)', 'hours' => 24, 'organizer' => 'Coursera', 'category' => 'Teknikal', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Penilai dalaman geran penyelidikan RMC', 'role' => 'Penilai', 'category' => 'Kepakaran', 'date' => '2026'],
            ],
            'V-C' => [
                ['title' => 'Temu bual radio: keselamatan siber untuk keluarga', 'role' => 'Panel', 'category' => 'Media', 'date' => '2026'],
            ],
            'J2-A1' => [
                ['title' => 'Geran industri: pemantauan keselamatan rangkaian syarikat', 'role' => 'Ketua', 'fund' => 'Industri', 'value' => 45000, 'date' => '2026', 'source' => 'rms'],
                ['title' => 'PPRN: platform pengesanan penipuan dalam talian', 'role' => 'Ahli', 'fund' => 'KPT', 'value' => 120000, 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Geran antarabangsa: IoT untuk bandar pintar', 'role' => 'Ahli', 'fund' => 'Antarabangsa', 'value' => 80000, 'date' => '2026', 'source' => 'rms'],
            ],
            'J2-A2' => [
                ['title' => 'Prototaip pengesan pencerobohan diuji di makmal rangkaian UIS', 'category' => 'Prototaip', 'date' => '2026', 'scope' => 'Institusi'],
            ],
            'J2-B1' => [
                ['title' => 'Artikel jurnal: pengesanan penipuan transaksi dalam talian', 'index' => 'Scopus', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Artikel jurnal: penilaian keselamatan peranti IoT rumah', 'index' => 'MyCite', 'role' => 'Penulis bersama', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Artikel jurnal: model bahasa Melayu ringan', 'index' => 'MyCite', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
        ],
    ],

    'pakar_pdp' => [
        'label' => 'Pakar PdP',
        'grade' => 'DK54',
        'jalur' => 'J1',
        'reviewed' => 'pp2',
        'default_score' => 5,
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 11],
                ['title' => '{course2}', 'session' => 'I', 'hours' => 10],
                ['title' => '{course3}', 'session' => 'II', 'hours' => 10],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.7, 'source' => 'sp3'],
                ['title' => 'e-Soal Selidik {course3}', 'session' => 'II', 'kind' => 'Penilaian pelajar', 'value' => 4.6, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'I', 'kind' => 'Pencerapan PdP', 'value' => 4.6],
            ],
            'I-C' => [
                ['evidence' => 'Pemetaan CLO-PLO lengkap untuk semua kursus'],
                ['evidence' => 'Fail kursus contoh untuk jabatan'],
                ['evidence' => 'Portfolio pengajaran'],
                ['evidence' => 'Laporan penambahbaikan berdasarkan analisis item peperiksaan'],
            ],
            'II-A' => [
                ['title' => 'Projek Tahun Akhir: permainan pendidikan matematik', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: aplikasi realiti terimbuh untuk makmal', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: sistem maklum balas kelas segera', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Pelajar Sarjana (Campuran): reka bentuk instruksi digital', 'level' => 'Sarjana (Campuran)', 'role' => 'Utama'],
            ],
            'II-C' => [
                ['title' => 'Penasihat Kelab Pembangun Permainan', 'role' => 'Penasihat', 'category' => 'Kelab', 'date' => '2026'],
                ['title' => 'Mentor pelajar dalam Pertandingan Inovasi PdP', 'role' => 'Mentor', 'category' => 'Pertandingan', 'date' => '2026'],
            ],
            'III-A' => [
                ['title' => 'Geran SoTL: pembelajaran berasaskan permainan', 'category' => 'Geran dalaman', 'role' => 'Ketua', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Artikel jurnal: kesan gamifikasi terhadap motivasi pelajar', 'category' => 'Artikel jurnal', 'date' => '2026', 'source' => 'rms'],
                ['title' => 'Kertas persidangan: kelas berbalik untuk kursus pengaturcaraan', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: kesan gamifikasi terhadap motivasi pelajar', 'index' => 'MyCite', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Program Pensijilan Pengajaran Universiti', 'hours' => 30, 'organizer' => 'AKEPT', 'category' => 'PdP', 'date' => '2026'],
                ['title' => 'Bengkel Reka Bentuk Penilaian Autentik', 'hours' => 12, 'organizer' => 'Pusat Kualiti', 'category' => 'PdP', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Jurulatih fasilitator Moodle fakulti', 'role' => 'Jurulatih', 'category' => 'Kepakaran', 'date' => '2026'],
            ],
            'V-C' => [
                ['title' => 'Video promosi program di media sosial UIS', 'role' => 'Penerbit', 'category' => 'Promosi', 'date' => '2026'],
            ],
            'J1-A' => [
                ['title' => 'Kelas berbalik untuk {course1}', 'session' => 'I', 'role' => 'Pensyarah', 'category' => 'Pedagogi', 'scope' => 'Kursus'],
                ['title' => 'Penilaian autentik berasaskan projek {course2}', 'session' => 'I', 'role' => 'Pensyarah', 'category' => 'Penilaian', 'scope' => 'Kursus'],
                ['title' => 'Bimbingan rakan sebaya untuk pelajar tahun satu', 'session' => 'II', 'role' => 'Penganjur', 'category' => 'Sokongan pelajar', 'scope' => 'Jabatan'],
                ['title' => 'Anugerah Pensyarah Harapan Fakulti', 'session' => 'II', 'role' => 'Penerima', 'category' => 'Pengiktirafan', 'scope' => 'Fakulti'],
            ],
            'J1-B' => [
                ['title' => 'Simulasi rangkaian maya untuk {course3}', 'session' => 'II', 'role' => 'Pembangun', 'category' => 'Teknologi PdP', 'scope' => 'Kursus'],
                ['title' => 'Bank soalan adaptif dalam Moodle', 'session' => 'I', 'role' => 'Pembangun', 'category' => 'Teknologi PdP', 'scope' => 'Jabatan'],
                ['title' => 'Pingat emas Pertandingan Inovasi PdP Kebangsaan', 'session' => 'II', 'role' => 'Ketua kumpulan', 'category' => 'Inovasi', 'scope' => 'Kebangsaan'],
            ],
            'J1-C' => [
                ['title' => 'Bengkel kelas berbalik untuk pensyarah UIS', 'session' => 'I', 'role' => 'Penceramah', 'category' => 'Perkongsian', 'scope' => 'Universiti'],
                ['title' => 'Mentor pensyarah baharu FMKK', 'session' => 'II', 'role' => 'Mentor', 'category' => 'Bimbingan', 'scope' => 'Fakulti'],
                ['title' => 'Pembentang amalan terbaik di seminar PdP IPTS', 'session' => 'II', 'role' => 'Pembentang', 'category' => 'Perkongsian', 'scope' => 'Kebangsaan'],
            ],
        ],
        'scores' => [
            'II-C' => [4, 5],
            'IV-B' => [5, 4],
            'V-A' => [5, 5, 5, 4, 5],
            'J1-A' => [5, 5, 4, 5],
            'J1-B' => [5, 4, 5],
            'J1-C' => [5, 4, 4],
        ],
        'pp2' => [
            'J1-A' => [2 => 5],
        ],
    ],

    'industri' => [
        'label' => 'Industri',
        'grade' => 'DK45',
        'jalur' => 'J4',
        'reviewed' => 'submitted',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 12],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 12],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course2}', 'session' => 'II', 'kind' => 'Penilaian pelajar', 'value' => 4.2, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'I', 'kind' => 'Pencerapan PdP', 'value' => 4.0],
            ],
            'I-C' => [
                ['evidence' => 'Laporan CQI'],
                ['evidence' => 'Fail kursus lengkap'],
                ['evidence' => 'Rekod penilaian'],
                ['evidence' => 'Kajian kes industri dimasukkan dalam tugasan'],
            ],
            'II-A' => [
                ['title' => 'Pelajar latihan industri di syarikat perisian', 'level' => 'Latihan Industri', 'role' => 'Utama'],
                ['title' => 'Pelajar latihan industri di agensi kerajaan', 'level' => 'Latihan Industri', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: sistem pengurusan stok untuk PKS', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'III-A' => [
                ['title' => 'Geran dalaman UIS: pendigitalan PKS tempatan', 'category' => 'Geran dalaman', 'role' => 'Ahli', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Kertas persidangan: kesediaan digital PKS', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Pensijilan AWS Cloud Practitioner', 'hours' => 20, 'organizer' => 'AWS', 'category' => 'Pensijilan profesional', 'date' => '2026'],
                ['title' => 'Penempatan pensyarah di industri (2 minggu)', 'hours' => 40, 'organizer' => 'Syarikat perisian tempatan', 'category' => 'Industri', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Penyelaras Latihan Industri fakulti', 'role' => 'Penyelaras', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'J4-A' => [
                ['title' => 'MoU FMKK dengan syarikat pembangunan perisian', 'role' => 'Penyelaras', 'category' => 'Perjanjian kerjasama', 'date' => '2026', 'scope' => 'Kebangsaan'],
                ['title' => 'Ahli panel penasihat industri program', 'role' => 'Penyelaras', 'category' => 'Jaringan', 'date' => '2026', 'scope' => 'Program'],
            ],
            'J4-B' => [
                ['title' => 'Konsultansi sistem tempahan untuk koperasi', 'role' => 'Perunding', 'category' => 'Konsultansi', 'date' => '2026', 'scope' => 'Negeri'],
                ['title' => 'Latihan Laravel untuk pegawai IT agensi negeri', 'role' => 'Jurulatih', 'category' => 'Latihan', 'date' => '2026', 'scope' => 'Negeri'],
                ['title' => 'Penilai pakar sistem e-perolehan majlis daerah', 'role' => 'Pakar', 'category' => 'Khidmat pakar', 'date' => '2026', 'scope' => 'Negeri'],
            ],
            'J4-C' => [
                ['title' => 'Kelas komputer asas untuk warga emas', 'role' => 'Pengajar', 'category' => 'Komuniti', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Program STEM pengaturcaraan di sekolah menengah', 'role' => 'Penganjur', 'category' => 'Pendidikan', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Laman web untuk masjid kariah', 'role' => 'Pembangun', 'category' => 'Sumbangan sosial', 'date' => '2026', 'scope' => 'Komuniti'],
            ],
        ],
    ],

    'khidmat' => [
        'label' => 'Khidmat masyarakat',
        'grade' => 'DK45',
        'jalur' => 'J4',
        'reviewed' => 'pp2',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 10],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 13],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.1, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'II', 'kind' => 'Pencerapan PdP', 'value' => 3.9],
            ],
            'I-C' => [[], [], [], []],
            'II-A' => [
                ['title' => 'Program Khidmat Ummah pelajar tahun dua', 'level' => 'Program Khidmat Ummah / Latihan Bina Insan', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: aplikasi derma makanan', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'II-C' => [
                ['title' => 'Penasihat Sekretariat Sukarelawan Mahasiswa', 'role' => 'Penasihat', 'category' => 'Kesukarelawanan', 'date' => '2026'],
            ],
            'III-A' => [
                ['title' => 'Kertas cadangan geran komuniti', 'category' => 'Geran komuniti', 'role' => 'Proposal', 'date' => '2026'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Pengurusan Program Komuniti', 'hours' => 12, 'organizer' => 'Pusat Khidmat Komuniti', 'category' => 'Komuniti', 'date' => '2026'],
                ['title' => 'Bengkel OBE', 'hours' => 8, 'organizer' => 'Pusat Kualiti', 'category' => 'PdP', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Ahli Jawatankuasa Hal Ehwal Pelajar fakulti', 'role' => 'Ahli', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'V-C' => [
                ['title' => 'Liputan akhbar: program celik digital komuniti', 'role' => 'Penyelaras', 'category' => 'Media', 'date' => '2026'],
            ],
            'J4-A' => [
                ['title' => 'Kerjasama dengan pejabat ADUN untuk celik digital', 'role' => 'Penyelaras', 'category' => 'Jaringan', 'date' => '2026', 'scope' => 'Negeri'],
            ],
            'J4-B' => [
                ['title' => 'Khidmat nasihat ICT untuk sekolah tahfiz', 'role' => 'Penasihat', 'category' => 'Khidmat pakar', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Latihan Google Workspace untuk guru sekolah agama', 'role' => 'Jurulatih', 'category' => 'Latihan', 'date' => '2026', 'scope' => 'Negeri'],
            ],
            'J4-C' => [
                ['title' => 'Program celik digital untuk ibu tunggal', 'role' => 'Ketua program', 'category' => 'Komuniti', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Baik pulih komputer terpakai untuk keluarga B40', 'role' => 'Penganjur', 'category' => 'Sumbangan sosial', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Kelas pengaturcaraan percuma untuk remaja kampung', 'role' => 'Pengajar', 'category' => 'Pendidikan', 'date' => '2026', 'scope' => 'Komuniti'],
                ['title' => 'Sukarelawan bantuan banjir: pemulihan data mangsa', 'role' => 'Sukarelawan', 'category' => 'Bantuan bencana', 'date' => '2026', 'scope' => 'Negeri'],
            ],
        ],
        'scores' => [
            'I-C' => [4, 4, 3, 4],
            'II-B' => [4, 3],
            'II-C' => [5],
            'V-A' => [5, 4, 5, 4, 4],
            'J4-A' => [4],
            'J4-B' => [4, 3],
            'J4-C' => [5, 5, 4, 5],
        ],
        'pp2' => [
            'J4-B' => [1 => 4],
        ],
    ],

    'penyelidik_muda' => [
        'label' => 'Penyelidik muda',
        'grade' => 'DK45',
        'jalur' => 'J2',
        'impact_path' => 'A',
        'reviewed' => 'pp1',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 11],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 11],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 3.9, 'source' => 'sp3'],
                ['title' => 'Pencerapan oleh Ketua Jabatan', 'session' => 'II', 'kind' => 'Pencerapan PdP', 'value' => 3.7],
            ],
            'I-C' => [[], [], [], []],
            'II-A' => [
                ['title' => 'Projek Tahun Akhir: pengesanan berita palsu', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Projek Tahun Akhir: analisis sentimen ulasan produk', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
                ['title' => 'Pelajar Sarjana (Penyelidikan): pengelasan teks hukum', 'level' => 'Sarjana (Penyelidikan)', 'role' => 'Bersama'],
            ],
            'III-A' => [
                ['title' => 'Geran dalaman UIS: pengesanan berita palsu', 'category' => 'Geran dalaman', 'role' => 'Ketua', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-B' => [
                ['title' => 'Kertas persidangan: pengesanan berita palsu berbahasa Melayu', 'category' => 'Prosiding persidangan', 'date' => '2026', 'source' => 'rms'],
            ],
            'III-C' => [
                ['title' => 'Artikel jurnal: set data berita palsu Melayu', 'index' => 'MyCite', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
            'IV-A' => [
                ['title' => 'Bengkel Penulisan Artikel Berimpak Tinggi', 'hours' => 16, 'organizer' => 'RMC', 'category' => 'Penyelidikan', 'date' => '2026'],
                ['title' => 'Kursus Statistik untuk Penyelidik', 'hours' => 14, 'organizer' => 'IPS', 'category' => 'Penyelidikan', 'date' => '2026'],
            ],
            'V-A' => [[], [], [], [], []],
            'V-B' => [
                ['title' => 'Ahli Jawatankuasa Penyelidikan Fakulti', 'role' => 'Ahli', 'category' => 'Jawatankuasa fakulti', 'date' => '2026'],
            ],
            'J2-A1' => [
                ['title' => 'Geran industri kecil: penapis spam SMS', 'role' => 'Ahli', 'fund' => 'Industri', 'value' => 15000, 'date' => '2026', 'source' => 'rms'],
            ],
            'J2-A2' => [
                ['title' => 'Set data berita palsu dimuat naik ke repositori terbuka', 'category' => 'Data terbuka', 'date' => '2026', 'scope' => 'Kebangsaan'],
            ],
            'J2-B1' => [
                ['title' => 'Artikel jurnal: penapisan spam SMS dengan pembelajaran mesin', 'index' => 'MyCite', 'role' => 'Penulis utama', 'date' => '2026', 'source' => 'rms'],
            ],
        ],
        'scores' => [
            'I-C' => [4, 3, 3, 4],
            'II-B' => [3, 4, 3],
            'IV-B' => [4, 3],
            'V-A' => [4, 4, 4, 3, 4],
            'V-B' => [3],
        ],
        'overall' => ['J2-A2' => 2],
    ],

    'draf' => [
        'label' => 'Draf separuh',
        'grade' => 'DK45',
        'jalur' => 'J1',
        'reviewed' => 'none',
        'records' => [
            'I-A' => [
                ['title' => '{course1}', 'session' => 'I', 'hours' => 12],
                ['title' => '{course2}', 'session' => 'II', 'hours' => 10],
            ],
            'I-B' => [
                ['title' => 'e-Soal Selidik {course1}', 'session' => 'I', 'kind' => 'Penilaian pelajar', 'value' => 4.0, 'source' => 'sp3'],
            ],
            'II-A' => [
                ['title' => 'Projek Tahun Akhir: sistem e-katalog perpustakaan', 'level' => 'Projek Tahun Akhir', 'role' => 'Utama'],
            ],
            'IV-A' => [
                ['title' => 'Kursus Asas Pengajaran Universiti', 'hours' => 24, 'organizer' => 'AKEPT', 'category' => 'PdP', 'date' => '2026'],
            ],
            'J1-A' => [
                ['title' => 'Pembelajaran koperatif dalam {course1}', 'session' => 'I', 'role' => 'Pensyarah', 'category' => 'Pedagogi', 'scope' => 'Kursus'],
            ],
        ],
    ],
];
