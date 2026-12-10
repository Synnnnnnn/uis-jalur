<?php

namespace App\Models;

use App\Enums\Grade;
use App\Enums\ScoringMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One rubric component (I-A, J2-B1, B-III ...). Seeded from database/data/teras_jalur_2026.json.
 */
#[Fillable([
    'scheme', 'code', 'group_code', 'title', 'method', 'weights_by_grade', 'minimum_records',
    'shares_records_of', 'fields', 'criteria', 'rubric', 'grade_indicators', 'help', 'sort_order',
])]
class Component extends Model
{
    protected function casts(): array
    {
        return [
            'method' => ScoringMethod::class,
            'weights_by_grade' => 'array',
            'fields' => 'array',
            'criteria' => 'array',
            'rubric' => 'array',
            'grade_indicators' => 'array',
        ];
    }

    /** @return HasMany<Record, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }

    /** Maximum mark for this component at the given grade. */
    public function weightFor(Grade|string $grade): float
    {
        $grade = $grade instanceof Grade ? $grade->value : $grade;

        return (float) ($this->weights_by_grade[$grade] ?? 0);
    }

    public function isTeras(): bool
    {
        return in_array($this->group_code, ['I', 'II', 'III', 'IV', 'V'], true);
    }

    public function isJalur(): bool
    {
        return str_starts_with($this->group_code, 'J');
    }

    public function isBonus(): bool
    {
        return $this->group_code === 'B';
    }

    /**
     * Components that apply to an evaluation: all of TERAS, bonus, and the chosen jalur only.
     *
     * @param  Builder<Component>  $query
     */
    public function scopeApplicableTo(Builder $query, Evaluation $evaluation): void
    {
        $groups = ['I', 'II', 'III', 'IV', 'V', 'B'];

        if ($evaluation->jalur !== null) {
            $groups[] = $evaluation->jalur->value;
        }

        $query->where('scheme', $evaluation->cycle->scheme)
            ->whereIn('group_code', $groups)
            ->orderBy('sort_order');
    }
}
