<?php

namespace App\Scoring;

/**
 * An evaluator's decision on one row: valid/invalid, a raw score (validated by the engine,
 * so bad input is reported as incomplete instead of crashing), and a note.
 */
final readonly class RowDecision
{
    public function __construct(
        public string $status,          // 'valid' | 'invalid'
        public mixed $score = null,     // expected 1..5 for rubric components
        public string $note = '',
    ) {}

    public function isValid(): bool
    {
        return $this->status === 'valid';
    }

    public function isInvalid(): bool
    {
        return $this->status === 'invalid';
    }
}
