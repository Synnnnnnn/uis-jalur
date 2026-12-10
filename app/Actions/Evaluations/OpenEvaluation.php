<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\User;
use App\Support\EvaluatorChain;
use Illuminate\Support\Facades\DB;

/**
 * Opens LNPT evaluations for a cycle.
 *
 * - Snapshots the PYD's grade and position from their staff record, so later HR changes
 *   don't alter this cycle's weights.
 * - Creates one empty record per fixed criterion (I-C, V-A), so PP1/PP2 have something to
 *   review even if the PYD adds no evidence for a criterion.
 */
class OpenEvaluation
{
    /**
     * Open (or return the existing) evaluation for one staff member.
     */
    public function open(Cycle $cycle, User $staff, ?User $pp1 = null, ?User $pp2 = null): Evaluation
    {
        // Evaluators not given are suggested from positions (EvaluatorChain); HR can change them.
        if ($pp1 === null || $pp2 === null) {
            $chain = EvaluatorChain::for($staff);
            $pp1 ??= $chain['pp1'];
            $pp2 ??= $chain['pp2'];
        }

        return DB::transaction(function () use ($cycle, $staff, $pp1, $pp2) {
            $evaluation = Evaluation::firstOrCreate(
                ['cycle_id' => $cycle->id, 'user_id' => $staff->id],
                [
                    'pp1_id' => $pp1?->id,
                    'pp2_id' => $pp2?->id,
                    'grade' => $staff->grade,
                    'position' => $staff->position,
                    'status' => EvaluationStatus::Draft,
                ],
            );

            // An existing LNPT keeps the evaluators HR tagged; only empty places are filled.
            if (! $evaluation->wasRecentlyCreated) {
                $gaps = array_filter([
                    'pp1_id' => $evaluation->pp1_id === null ? $pp1?->id : null,
                    'pp2_id' => $evaluation->pp2_id === null ? $pp2?->id : null,
                ]);

                if ($gaps !== []) {
                    $evaluation->update($gaps);
                }
            }

            $this->ensureCriteriaRecords($evaluation);

            if ($evaluation->wasRecentlyCreated) {
                AuditLog::record('evaluation.opened', $evaluation, ['cycle' => $cycle->title, 'staff_no' => $staff->staff_no]);
            }

            return $evaluation;
        });
    }

    /**
     * Open evaluations for every active staff member who has a grade (academic staff).
     * Staff who already have one in this cycle keep it; returns how many were created.
     * Use fillMissingEvaluators() for LNPTs opened earlier without PP1 or PP2.
     */
    public function forAllActiveStaff(Cycle $cycle): int
    {
        $created = 0;

        User::query()
            ->where('is_active', true)
            ->whereNotNull('grade')
            ->whereDoesntHave('evaluations', fn ($q) => $q->where('cycle_id', $cycle->id))
            ->each(function (User $staff) use ($cycle, &$created) {
                $this->open($cycle, $staff);
                $created++;
            });

        return $created;
    }

    /**
     * Give LNPTs in this cycle that have no PP1 or PP2 the evaluators their positions suggest.
     * Never replaces someone HR tagged. Returns how many LNPTs were changed.
     */
    public function fillMissingEvaluators(Cycle $cycle): int
    {
        $filled = 0;

        $cycle->evaluations()
            ->with('pyd')
            ->where(fn ($q) => $q->whereNull('pp1_id')->orWhereNull('pp2_id'))
            ->each(function (Evaluation $evaluation) use (&$filled) {
                $chain = EvaluatorChain::for($evaluation->pyd);
                $gaps = array_filter([
                    'pp1_id' => $evaluation->pp1_id === null ? $chain['pp1']?->id : null,
                    'pp2_id' => $evaluation->pp2_id === null ? $chain['pp2']?->id : null,
                ]);

                if ($gaps !== []) {
                    $evaluation->update($gaps);
                    $filled++;
                }
            });

        return $filled;
    }

    /**
     * One record per fixed criterion, keyed by the criterion's position ("0", "1", ...).
     * Safe to call more than once.
     */
    public function ensureCriteriaRecords(Evaluation $evaluation): void
    {
        $components = Component::query()
            ->where('scheme', $evaluation->cycle->scheme)
            ->whereNotNull('criteria')
            ->get();

        foreach ($components as $component) {
            foreach ($component->criteria ?? [] as $index => $criterion) {
                Record::firstOrCreate(
                    [
                        'evaluation_id' => $evaluation->id,
                        'component_id' => $component->id,
                        'criterion_key' => (string) $index,
                    ],
                    ['title' => $criterion],
                );
            }
        }
    }
}
