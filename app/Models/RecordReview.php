<?php

namespace App\Models;

use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PP1's or PP2's decision on one record under one component: valid/invalid plus an
 * optional 1..5 score. component_id is usually the record's own component; for components
 * that score another component's records (II-B, IV-B, J2-B2) it is the scoring component.
 */
#[Fillable(['record_id', 'component_id', 'reviewer_id', 'stage', 'status', 'score', 'note'])]
class RecordReview extends Model
{
    protected function casts(): array
    {
        return [
            'stage' => ReviewStage::class,
            'status' => ReviewStatus::class,
            'score' => 'integer',
        ];
    }

    /** @return BelongsTo<Record, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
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

    public function isValid(): bool
    {
        return $this->status === ReviewStatus::Valid;
    }
}
