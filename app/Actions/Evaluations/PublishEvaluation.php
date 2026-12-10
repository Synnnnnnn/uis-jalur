<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\EvaluationResult;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HR publishes an evaluation, as in the prototype's /api/publish:
 *  - only after PP1 and PP2 have both submitted (status Selesai PP2);
 *  - only once the cycle's PP1/PP2 weighting and scoring policies are confirmed;
 *  - bonus (only when the cycle enables it): HR approves an amount per bonus component, capped
 *    at its maximum, and any bonus needs a record under that component and a justification;
 *  - the final mark is TERAS + JALUR + bonus, capped at config('lnpt.final_mark_cap') (100):
 *    bonus can fill the gap up to 100 but never goes past it. The approved bonus is kept as
 *    approved; the uncapped sum is kept in the breakdown.
 * The marks are frozen in evaluation_results, so later changes to rules cannot alter them.
 */
class PublishEvaluation
{
    public function __construct(private readonly EvaluationScorer $scorer) {}

    /**
     * @param  array<string, float|int|string|null>  $bonus  approved bonus per bonus component code
     *
     * @throws ValidationException with the reason under "publish"
     */
    public function handle(Evaluation $evaluation, User $hr, array $bonus = [], string $reason = ''): EvaluationResult
    {
        $evaluation->loadMissing('cycle');
        $cycle = $evaluation->cycle;

        $this->fail(
            $evaluation->status !== EvaluationStatus::Pp2Done,
            'Hanya LNPT yang telah dinilai oleh PP1 dan PP2 boleh diterbitkan.',
        );
        $this->fail(
            ! $cycle->setting('combine_confirmed') || ! $cycle->setting('rules_confirmed'),
            'Sahkan wajaran PP1/PP2 dan dasar pemarkahan dalam tetapan kitaran dahulu.',
        );

        $final = $this->scorer->final($evaluation);
        $this->fail(! $final->isComplete(), 'Penilaian PP1 atau PP2 belum lengkap.');

        $reason = trim($reason);
        $approvals = $this->bonusApprovals($evaluation, $bonus, $reason);

        return DB::transaction(function () use ($evaluation, $hr, $final, $approvals, $reason) {
            // Bonus approvals are component reviews at the admin stage (read by approvedBonus()).
            ComponentReview::where('evaluation_id', $evaluation->id)->where('stage', ReviewStage::Admin)->delete();

            foreach ($approvals as $componentId => $amount) {
                ComponentReview::create([
                    'evaluation_id' => $evaluation->id,
                    'component_id' => $componentId,
                    'reviewer_id' => $hr->id,
                    'stage' => ReviewStage::Admin,
                    'overall_score' => $amount,
                    'note' => $reason ?: null,
                ]);
            }

            $evaluation->unsetRelation('componentReviews');
            $bonusTotal = $this->scorer->approvedBonus($evaluation);
            $pp1 = $this->scorer->score($evaluation, ReviewStage::Pp1);
            $pp2 = $this->scorer->score($evaluation, ReviewStage::Pp2);

            $uncapped = $final->base() + $bonusTotal;
            $cap = (float) config('lnpt.final_mark_cap', 100);

            $result = EvaluationResult::updateOrCreate(
                ['evaluation_id' => $evaluation->id],
                [
                    'teras' => round($final->teras, 2),
                    'jalur' => round($final->jalur, 2),
                    'bonus' => round($bonusTotal, 2),
                    'total' => round(min($cap, $uncapped), 2),
                    'breakdown' => [
                        'pp1_weight' => $evaluation->cycle->pp1Weight(),
                        'pp1' => ['teras' => $pp1->teras, 'jalur' => $pp1->jalur, 'base' => $pp1->base()],
                        'pp2' => ['teras' => $pp2->teras, 'jalur' => $pp2->jalur, 'base' => $pp2->base()],
                        'final' => $final->toArray(),
                        'bonus' => $approvals,
                        'final_mark_cap' => $cap,
                        'uncapped_total' => round($uncapped, 2),
                    ],
                    'legacy_total' => $evaluation->legacy_mark,
                    'calculated_at' => now(),
                ],
            );

            $evaluation->update([
                'status' => EvaluationStatus::Published,
                'published_at' => now(),
                'published_by' => $hr->id,
            ]);

            AuditLog::record('evaluation.published', $evaluation, [
                'total' => (float) $result->total,
                'bonus' => (float) $result->bonus,
                'reason' => $reason ?: null,
            ]);

            return $result;
        });
    }

    /**
     * Bonus amounts HR may approve, by component id. Empty when the cycle has bonus switched off.
     *
     * @return array<int, float>
     */
    private function bonusApprovals(Evaluation $evaluation, array $bonus, string $reason): array
    {
        if (! $evaluation->cycle->setting('bonus_enabled')) {
            return [];
        }

        $grade = $evaluation->grade->value;
        $approvals = [];

        foreach (Component::query()->applicableTo($evaluation)->where('group_code', 'B')->get() as $component) {
            $amount = is_numeric($bonus[$component->code] ?? null) ? (float) $bonus[$component->code] : 0.0;

            if ($amount <= 0) {
                continue;
            }

            $this->fail($amount > $component->weightFor($grade), "{$component->code}: bonus melebihi had {$component->weightFor($grade)} markah.");
            $this->fail(
                ! $evaluation->records()->where('component_id', $component->id)->exists(),
                "{$component->code}: bonus memerlukan rekod pencapaian sebagai bukti.",
            );
            $this->fail($reason === '', 'Bonus memerlukan justifikasi kelulusan.');

            $approvals[$component->id] = $amount;
        }

        return $approvals;
    }

    private function fail(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['publish' => $message]);
        }
    }
}
