<?php

namespace App\Scoring;

/**
 * One evaluation, as seen through one set of decisions (PP1's, or the final PP2-over-PP1 view).
 */
final readonly class ScoringInput
{
    /**
     * @param  list<ComponentInput>  $components  in rubric order (order affects float sums)
     * @param  array<string, mixed>  $settings  min_policy (warn|factor), index_policy (count|category)
     */
    public function __construct(
        public string $grade,
        public float $teachingTarget,
        public array $components,
        public array $settings = [],
    ) {}

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }
}
