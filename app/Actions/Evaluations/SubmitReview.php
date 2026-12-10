<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Models\AuditLog;
use App\Models\Evaluation;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * PP1 or PP2 submits their evaluation. As in the prototype: only on their turn and inside
 * their window, and only once every record is decided, every judgement scored, every
 * rejection explained and every empty component confirmed. After this, their part is locked.
 */
class SubmitReview
{
    public function __construct(private readonly EvaluationScorer $scorer) {}

    /**
     * @throws ValidationException listing what is still missing under the "submit" key
     */
    public function handle(Evaluation $evaluation, User $reviewer): void
    {
        Gate::forUser($reviewer)->authorize('review-evaluation', $evaluation);

        /** @var ReviewStage $stage */
        $stage = $evaluation->stageFor($reviewer);
        $result = $this->scorer->score($evaluation->fresh(), $stage);

        if (! $result->isComplete()) {
            throw ValidationException::withMessages([
                'submit' => array_map(fn (string $item) => "Belum lengkap: {$item}", $result->incomplete),
            ]);
        }

        $evaluation->update($stage === ReviewStage::Pp1
            ? ['status' => EvaluationStatus::Pp1Done, 'pp1_submitted_at' => now()]
            : ['status' => EvaluationStatus::Pp2Done, 'pp2_submitted_at' => now()]);

        AuditLog::record("evaluation.{$stage->value}_submitted", $evaluation, [
            'teras' => round($result->teras, 2),
            'jalur' => round($result->jalur, 2),
        ]);
    }
}
