-- Export academic sessions and FMKK courses from SP3 (E-Soal Selidik) for e-LNPT.
--
-- Run each query against SP3's database (HeidiSQL, TablePlus or the mysql client) and save each
-- result as CSV WITH a header row, e.g. storage/app/private/imports/sessions.csv and courses.csv.
-- Then, in e-LNPT:
--
--     php artisan lnpt:import-academic sessions storage/app/private/imports/sessions.csv --dry-run
--     php artisan lnpt:import-academic sessions storage/app/private/imports/sessions.csv
--     php artisan lnpt:import-academic courses  storage/app/private/imports/courses.csv --dry-run
--     php artisan lnpt:import-academic courses  storage/app/private/imports/courses.csv
--
-- Neither file holds personal data. Running an import again updates rows instead of duplicating.


-- 1. Academic sessions (all programme types; the LNPT form only offers those inside the cycle's dates)

SELECT
    s.session_code      AS session_code,
    s.academic_year     AS academic_year,
    s.term              AS term,
    pt.name             AS programme_type,
    s.start_date        AS start_date,
    s.end_date          AS end_date
FROM academic_sessions s
LEFT JOIN programme_types pt ON pt.id = s.programme_type_id
WHERE s.session_code IS NOT NULL
ORDER BY s.start_date, s.session_code;


-- 2. Courses taught in FMKK programmes
--    faculty_code must match the faculty code in e-LNPT (/admin -> Fakulti). Your staff import
--    created FMKK with the code shown there (e.g. S4); change 'S4' below if yours differs.
--    Check SP3's codes with: SELECT faculty_code, faculty_name FROM faculty;

SELECT DISTINCT
    c.course_code       AS course_code,
    c.course_name       AS course_name,
    c.credit_hours      AS credit_hours,
    f.faculty_code      AS faculty_code
FROM courses c
JOIN course_programme cp ON cp.course_id = c.course_id
JOIN programmes p        ON p.programme_id = cp.programme_id
JOIN faculty f           ON f.faculty_id = p.faculty_id
WHERE f.faculty_code = 'S4'
  AND c.course_code IS NOT NULL
ORDER BY c.course_code;
