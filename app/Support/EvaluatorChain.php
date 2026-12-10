<?php

namespace App\Support;

use App\Enums\Position;
use App\Models\User;

/**
 * Suggests PP1 and PP2 for a PYD from staff positions (users.position):
 *
 *   PYD                PP1                                 PP2
 *   lecturer           Ketua Jabatan of their department   Dekan of their faculty
 *   Ketua Jabatan      Dekan of their faculty              Timbalan Naib Canselor
 *   Dekan              Timbalan Naib Canselor              Naib Canselor
 *
 * Only active staff are suggested, never the PYD themselves. A missing holder comes back as
 * null, so HR can see the gap and tag someone by hand. With more than one TNC, the first one
 * (lowest id) is suggested until we know which TNC evaluates which dean.
 */
final class EvaluatorChain
{
    /** @return array{pp1: ?User, pp2: ?User} */
    public static function for(User $pyd): array
    {
        $holder = function (Position $position, ?string $column = null, ?int $value = null) use ($pyd): ?User {
            if ($column !== null && $value === null) {
                return null; // e.g. PYD has no department, so there is no head of it
            }

            return User::query()
                ->where('is_active', true)
                ->where('position', $position->value)
                ->whereKeyNot($pyd->getKey())
                ->when($column, fn ($q) => $q->where($column, $value))
                ->orderBy('id')
                ->first();
        };

        $headOfDepartment = fn () => $holder(Position::KetuaJabatan, 'department_id', $pyd->department_id);
        $dean = fn () => $holder(Position::Dekan, 'faculty_id', $pyd->faculty_id);
        $deputyVc = fn () => $holder(Position::TimbalanNaibCanselor);
        $vc = fn () => $holder(Position::NaibCanselor);

        return match ($pyd->position) {
            Position::Dekan->value => ['pp1' => $deputyVc(), 'pp2' => $vc()],
            Position::KetuaJabatan->value => ['pp1' => $dean(), 'pp2' => $deputyVc()],
            default => ['pp1' => $headOfDepartment(), 'pp2' => $dean()],
        };
    }
}
