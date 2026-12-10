<?php

namespace App\Actions\Staff;

use App\Enums\Grade;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Imports staff, faculties and departments from CSV rows (today: exported from SP3; later the
 * HR export can use the same columns).
 *
 * Columns: staff_no, name, email, faculty_code, faculty_name, department_code, department_name,
 * is_head (1 = Head of Department). Optional: grade, position.
 *
 * Safe to run again: staff are matched by staff_no, faculties by code, departments by faculty +
 * code. It fills and refreshes identity and organisation data only. Grade, position, admin
 * rights and evaluator assignments are HR's job and are never overwritten, except that a new
 * Head of Department with no position yet gets "Ketua Jabatan".
 */
class ImportStaff
{
    public const REQUIRED_COLUMNS = ['staff_no', 'name', 'email', 'faculty_code'];

    /**
     * @param  iterable<int, array<string, string|null>>  $rows  rows keyed by lower-case column name
     * @return array{created: int, updated: int, unchanged: int, faculties: int, departments: int, skipped: list<string>}
     */
    public function import(iterable $rows, bool $dryRun = false): array
    {
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'faculties' => 0, 'departments' => 0, 'skipped' => []];
        $seen = [];

        DB::beginTransaction();

        try {
            foreach ($rows as $line => $row) {
                $staffNo = self::normalizeStaffNo($row['staff_no'] ?? null);
                $name = trim((string) ($row['name'] ?? ''));
                $email = Str::lower(trim((string) ($row['email'] ?? '')));
                $facultyCode = Str::upper(trim((string) ($row['faculty_code'] ?? '')));

                if ($staffNo === null || $name === '' || $facultyCode === '') {
                    $result['skipped'][] = "Line {$line}: staff_no, name and faculty_code are required.";

                    continue;
                }

                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $result['skipped'][] = "Line {$line} ({$staffNo}): invalid or missing e-mail.";

                    continue;
                }

                if (isset($seen[$staffNo])) {
                    $result['skipped'][] = "Line {$line} ({$staffNo}): duplicate of line {$seen[$staffNo]}.";

                    continue;
                }
                $seen[$staffNo] = $line;

                $faculty = $this->faculty($facultyCode, $row['faculty_name'] ?? null, $result);
                $department = $this->department($faculty, $row['department_code'] ?? null, $row['department_name'] ?? null, $result);

                $user = User::where('staff_no', $staffNo)->first();
                $emailOwner = User::where('email', $email)->where('staff_no', '!=', $staffNo)->value('staff_no');

                if ($emailOwner !== null) {
                    $result['skipped'][] = "Line {$line} ({$staffNo}): e-mail {$email} already belongs to staff {$emailOwner}.";

                    continue;
                }

                $isHead = in_array(Str::lower(trim((string) ($row['is_head'] ?? ''))), ['1', 'true', 'yes', 'ya'], true);
                $attributes = array_filter([
                    'name' => $name,
                    'email' => $email,
                    'faculty_id' => $faculty->id,
                    'department_id' => $department?->id, // a blank department keeps the current one
                ], fn ($value) => $value !== null);

                if ($user === null) {
                    $user = new User([
                        ...$attributes,
                        'staff_no' => $staffNo,
                        // Random password: staff sign in via "forgot password" (or SSO later).
                        'password' => Str::password(32),
                        // An unknown grade (typo, old code) is left empty for HR rather than failing the import.
                        'grade' => Grade::tryFrom(Str::upper(trim((string) ($row['grade'] ?? '')))),
                        'position' => filled($row['position'] ?? null) ? $row['position'] : ($isHead ? 'Ketua Jabatan' : 'Pensyarah'),
                        'is_active' => true,
                    ]);
                    $user->email_verified_at = now();
                    $user->save();
                    $result['created']++;

                    continue;
                }

                $user->fill($attributes);

                if ($isHead && blank($user->position)) {
                    $user->position = 'Ketua Jabatan';
                }

                if ($user->isDirty()) {
                    $user->save();
                    $result['updated']++;
                } else {
                    $result['unchanged']++;
                }
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                AuditLog::record('staff.imported', null, array_diff_key($result, ['skipped' => true]) + ['skipped' => count($result['skipped'])]);
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $result;
    }

    /**
     * Read the staff CSV (see App\Support\CsvReader).
     *
     * @return array<int, array<string, string|null>>
     */
    public function readCsv(string $path): array
    {
        return CsvReader::read($path, self::REQUIRED_COLUMNS);
    }

    /** Staff numbers are stored without leading zeros (same rule as SP3), e.g. "0132" -> "132". */
    public static function normalizeStaffNo(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return ltrim($value, '0') === '' ? '0' : ltrim($value, '0');
    }

    private function faculty(string $code, ?string $name, array &$result): Faculty
    {
        $faculty = Faculty::firstOrNew(['code' => $code]);

        if (filled($name)) {
            $faculty->name = trim($name);
        }

        $faculty->name ??= $code;

        if (! $faculty->exists) {
            $result['faculties']++;
        }

        $faculty->save();

        return $faculty;
    }

    private function department(Faculty $faculty, ?string $code, ?string $name, array &$result): ?Department
    {
        $code = Str::upper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        $department = Department::firstOrNew(['faculty_id' => $faculty->id, 'code' => $code]);

        if (filled($name)) {
            $department->name = trim($name);
        }

        $department->name ??= $code;

        if (! $department->exists) {
            $result['departments']++;
        }

        $department->save();

        return $department;
    }
}
