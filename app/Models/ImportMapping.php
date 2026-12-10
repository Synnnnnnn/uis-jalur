<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Crosswalk row: an item in a source (2019 rubric, SP3, RMS, HR) -> a new component.
 * relation: same | different_scoring | partial
 */
#[Fillable(['source_system', 'source_item', 'component_id', 'relation', 'rule', 'notes'])]
class ImportMapping extends Model
{
    protected function casts(): array
    {
        return [
            'rule' => 'array',
        ];
    }

    /** @return BelongsTo<Component, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }
}
