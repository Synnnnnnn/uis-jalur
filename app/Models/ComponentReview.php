<?php

namespace App\Models;

use App\Enums\ReviewStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A decision about a whole component in one evaluation:
 * "no records, confirmed", an overall score (J2-A2 impact), or an approved bonus (stage = admin).
 */
#[Fillable(['evaluation_id', 'component_id', 'reviewer_id', 'stage', 'empty_confirmed', 'overall_score', 'note'])]
class ComponentReview extends Model
{
    protected function casts(): array
    {
        return [
            'stage' => ReviewStage::class,
            'empty_confirmed' => 'boolean',
            'overall_score' => 'decimal:2',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
