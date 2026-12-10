<?php

namespace App\Scoring;

final readonly class ComponentScore
{
    public function __construct(
        public string $code,
        public string $group,
        public float $mark,
        public float $max,
        public string $detail,
        public int $acceptedCount,
        public ?float $proposal = null, // bonus components only: evaluator's proposed bonus
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'group' => $this->group,
            'mark' => $this->mark,
            'max' => $this->max,
            'detail' => $this->detail,
            'accepted_count' => $this->acceptedCount,
            'proposal' => $this->proposal,
        ];
    }
}
