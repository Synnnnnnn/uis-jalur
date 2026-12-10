<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Frozen marks written when admin publishes an evaluation.
 * `legacy_total` holds the official old-scheme mark (e-Appraisal) for the comparison report.
 */
#[Fillable(['evaluation_id', 'teras', 'jalur', 'bonus', 'total', 'breakdown', 'legacy_total', 'calculated_at'])]
class EvaluationResult extends Model
{
    protected function casts(): array
    {
        return [
            'teras' => 'decimal:2',
            'jalur' => 'decimal:2',
            'bonus' => 'decimal:2',
            'total' => 'decimal:2',
            'legacy_total' => 'decimal:2',
            'breakdown' => 'array',
            'calculated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }
}
