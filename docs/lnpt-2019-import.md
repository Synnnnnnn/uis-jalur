# Converting LNPT 2019 data to TERAS + JALUR

Goal: show what the old 2019 LNPT form already provides for the new TERAS + JALUR rubric,
what needs an evaluator, and what the old form never collected.

## Steps

1. Import staff and set each lecturer's **grade** in `/admin` → Kakitangan (the grade sets the weights).
2. Create a cycle in `/admin` → Kitaran penilaian (e.g. "Ujian 2019").
3. Copy `database/templates/lnpt_2019_template.csv`, fill **one row per activity** from the 2019
   form, and save it under `storage/app/private/imports/` (kept out of git: it holds real data).
4. Preview, then import:

   ```
   php artisan lnpt:import-2019 storage/app/private/imports/lnpt_2019.csv --cycle="Ujian 2019" --dry-run
   php artisan lnpt:import-2019 storage/app/private/imports/lnpt_2019.csv --cycle="Ujian 2019"
   ```

5. Open **Analisis jurang 2019** in the sidebar.

Running the import again with a corrected file replaces that lecturer's earlier 2019 import.

## Columns

| Column | Required | What to put |
|---|---|---|
| `staff_no` | yes | Lecturer's staff number (leading zeros are ignored) |
| `item` | yes | 2019 item code, see below |
| `title` | yes | Short description of the activity |
| `mod` | once per lecturer | `A`, `B` or `C` (sets the jalur: A → J1, B → J2, C → J3) |
| `jalur` | optional | `J1`–`J4`, overrides the mod (e.g. to test J4) |
| `old_mark` | once per lecturer | Official 2019 LNPT mark, for comparison |
| `teaching_target` | optional | Teaching-hours target; default is the lowest in the jalur range |
| `session` | teaching | `I`, `II` or `III` |
| `hours` | teaching | Contact hours per week for that course in that session |
| `level` | supervision | One of the levels below |
| `role` | supervision, grants, others | Supervision: `Utama` / `Bersama`. Grants: `Ketua` / `Ahli` / `Proposal`. Others: free text |
| `index` | publications | One of the indexes below |
| `category` | optional | Level or type, e.g. `Kebangsaan`, `Jurnal` |
| `notes` | optional | Evidence: reference number, link, short note |

`mod`, `jalur`, `old_mark` and `teaching_target` only need to appear on **one** row of each lecturer.

## 2019 item codes and where they go

| Code | 2019 item | New component |
|---|---|---|
| `A-I-1` | Kegiatan luar tugas / khidmat ummah | J4-C if jalur J4, otherwise V-B |
| `A-I-2` | Khidmat pelajar | II-C |
| `A-II-1.1` | Jam mengajar (one row per course per session) | I-A |
| `A-II-1.1B` | Bilangan pelajar / subjek | none (2019 only) |
| `A-II-1.2` | Ketepatan masa tugasan PdP | I-C (evidence for the evaluator) |
| `A-II-1.3` | Komitmen jabatan (mesyuarat, jawatankuasa) | V-B |
| `A-II-2.1` | Penyeliaan | II-A (and II-B) |
| `A-II-2.2` | Persidangan / pembentangan | III-B |
| `A-II-2.3` | Penerbitan | III-B and III-C |
| `A-II-2.4` | Geran penyelidikan | III-A |
| `A-II-2.5` | Usaha dan inisiatif | none (2019 only) |
| `B` | Tugas pentadbiran (Mod C) | J3-A if jalur J3, otherwise V-B |
| `C` | Sahsiah | V-A (evidence for the evaluator) |

The full crosswalk, with notes, is in `database/seeders/Lnpt2019MappingSeeder.php`.

## Allowed values

- **level:** PhD, Sarjana (Penyelidikan), Sarjana (Campuran), Sarjana (Kerja Kursus), Projek Tahun Akhir,
  Latihan Industri, Praktikum, Program Khidmat Ummah / Latihan Bina Insan
- **index:** MyJurnal, MyCite, Scopus, WoS, ERA, Kajian Kes, SINTA 1–6 (write e.g. `SINTA 2`), Lain-lain

An unrecognised value is imported anyway and listed as a warning; it scores 0 in formulas.

## Reading the result

- **Dikira automatik:** the new formula scores it from 2019 data alone (I-A hours, II-A supervision,
  III-A/B/C research and publications). A component the 2019 form covers but where the lecturer had
  no activity scores 0.
- **Perlu skor penilai:** 2019 evidence exists, but the new rubric needs a PP1/PP2 judgement (1–5).
  No score is invented.
- **Tiada data 2019:** the 2019 form never collected it (student evaluation, CPD hours, most JALUR
  components). This is what the new rubric adds.
- **Hanya dalam LNPT 2019:** 2019 items with no place in the new rubric.

All 2019 records are treated as accepted: they were already verified by PPP/PPK under the old system.
