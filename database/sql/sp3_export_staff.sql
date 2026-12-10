-- Export lecturers of one faculty from SP3 (E-Soal Selidik) for the e-LNPT staff import.
--
-- Run this against SP3's database (HeidiSQL, TablePlus or the mysql client), then save the
-- result as CSV WITH a header row, e.g. storage/app/private/imports/fmkk_staff.csv, and run:
--
--     php artisan lnpt:import-staff storage/app/private/imports/fmkk_staff.csv --dry-run
--     php artisan lnpt:import-staff storage/app/private/imports/fmkk_staff.csv
--
-- The CSV holds real staff names and e-mails: keep it out of git (storage/ is already ignored)
-- and delete it after importing.
--
-- Change the faculty code below if needed (check: SELECT faculty_code, faculty_name FROM faculty;).

SELECT
    l.staff_number                                        AS staff_no,
    u.name                                                AS name,
    LOWER(u.email)                                        AS email,
    f.faculty_code                                        AS faculty_code,
    f.faculty_name                                        AS faculty_name,
    d.code                                                AS department_code,
    d.name                                                AS department_name,
    CASE WHEN d.head_lecturer_id = l.lecturer_id THEN 1 ELSE 0 END AS is_head
FROM lecturers l
JOIN users u        ON u.id = l.users_id
JOIN faculty f      ON f.faculty_id = l.faculty_id
LEFT JOIN departments d ON d.department_id = l.department_id
WHERE f.faculty_code = 'FMKK'
  AND l.staff_number IS NOT NULL
ORDER BY d.code, u.name;
