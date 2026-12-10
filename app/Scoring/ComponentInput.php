<?php

namespace App\Scoring;

use App\Enums\ScoringMethod;

/**
 * Everything the engine needs to score one component for one evaluation.
 */
final readonly class ComponentInput
{
    /** @param  list<ScoringRow>  $rows */
    public function __construct(
        public string $code,
        public string $group,
        public ScoringMethod $method,
        public float $weight,              // max mark at this PYD's grade
        public int $minimum = 0,           // JALUR minimum activities
        public bool $hasCriteria = false,  // fixed criteria rows (I-C, V-A): all must be accepted
        public array $rows = [],
        public bool $emptyConfirmed = false,
        public mixed $overallScore = null, // J2-A2 impact score, or bonus proposal
    ) {}

    public function isTeras(): bool
    {
        return in_array($this->group, ['I', 'II', 'III', 'IV', 'V'], true);
    }

    public function isJalur(): bool
    {
        return str_starts_with($this->group, 'J');
    }

    public function isBonus(): bool
    {
        return $this->group === 'B';
    }
}
