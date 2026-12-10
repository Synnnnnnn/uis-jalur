<?php

namespace App\Models;

use App\Enums\RecordSource;
use App\Enums\ReviewStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One achievement: a course taught, a paper, a grant, an activity.
 * Component-specific fields (hours, index, role, level...) live in `data`.
 */
#[Fillable([
    'evaluation_id', 'component_id', 'criterion_key', 'session', 'title', 'data', 'evidence',
    'source', 'source_ref',
])]
class Record extends Model
{
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'source' => RecordSource::class,
        ];
    }

    protected static function booted(): void
    {
        // The database cascade removes attachment rows but not the files on disk,
        // so delete attachments through Eloquent first (Attachment cleans up its file).
        static::deleting(function (Record $record): void {
            $record->attachments->each->delete();
        });
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<Component, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    /** @return HasMany<RecordReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(RecordReview::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** Read one component-specific field from `data`, e.g. $record->field('hours'). */
    public function field(string $key, mixed $default = null): mixed
    {
        return ($this->data ?? [])[$key] ?? $default;
    }

    /**
     * One evaluator's decision on this record under a component (PP1 and PP2 each decide for
     * themselves; the final mark combines both, see EvaluationScorer::final).
     * Pass the component doing the scoring (defaults to the record's own component).
     * Uses the loaded `reviews` relation when available to avoid extra queries.
     */
    public function reviewBy(ReviewStage $stage, ?int $componentId = null): ?RecordReview
    {
        $componentId ??= $this->component_id;
        $reviews = $this->relationLoaded('reviews') ? $this->reviews : $this->reviews()->get();

        return $reviews->first(fn (RecordReview $r) => (int) $r->component_id === (int) $componentId && $r->stage === $stage);
    }
}
