<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course from the SP3 catalogue, e.g. TDCS1023 FUNDAMENTALS OF PROGRAMMING.
 */
#[Fillable(['code', 'name', 'credit_hours', 'faculty_id'])]
class Course extends Model
{
    protected function casts(): array
    {
        return ['credit_hours' => 'integer'];
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }

    /**
     * "CODE NAME" suggestions for the course field: the lecturer's faculty first, or every
     * course if the lecturer has no faculty.
     *
     * @return list<string>
     */
    public static function suggestionsFor(?User $lecturer): array
    {
        return static::query()
            ->when($lecturer?->faculty_id, fn ($q, $facultyId) => $q->where('faculty_id', $facultyId))
            ->orderBy('code')
            ->get(['code', 'name'])
            ->map(fn (Course $course) => $course->label())
            ->all();
    }
}
