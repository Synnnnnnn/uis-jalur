<?php

namespace App\Scoring;

/**
 * The engine's output. Marks are unrounded floats; round only for display or storage.
 */
final readonly class ScoreResult
{
    /**
     * @param  array<string, ComponentScore>  $items  keyed by component code, in rubric order
     * @param  list<string>  $warnings  shown to evaluators, do not block submission
     * @param  list<string>  $incomplete  things the evaluator must still do before submitting
     */
    public function __construct(
        public array $items,
        public float $teras,
        public float $jalur,
        public array $warnings,
        public array $incomplete,
    ) {}

    /** TERAS + JALUR, without bonus (bonus is approved separately by admin). */
    public function base(): float
    {
        return $this->teras + $this->jalur;
    }

    public function isComplete(): bool
    {
        return $this->incomplete === [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'teras' => $this->teras,
            'jalur' => $this->jalur,
            'base' => $this->base(),
            'items' => array_map(fn (ComponentScore $s) => $s->toArray(), $this->items),
            'warnings' => $this->warnings,
            'incomplete' => $this->incomplete,
        ];
    }
}
