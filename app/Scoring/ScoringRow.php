<?php

namespace App\Scoring;

/**
 * One row the evaluator judges: a PYD record, or a fixed criterion (I-C, V-A).
 * `fields` holds component-specific values: hours, kind, value, level, role, index...
 */
final readonly class ScoringRow
{
    /** @param  array<string, mixed>  $fields */
    public function __construct(
        public string $id,
        public string $title,
        public array $fields = [],
        public ?RowDecision $decision = null,
    ) {}

    public function field(string $key): mixed
    {
        return $this->fields[$key] ?? null;
    }
}
