<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Models\AuditLog;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\RecordReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HR reopens one stage of an evaluation, as in the prototype's /api/reopen. Everything after
 * that stage is undone, and a published result is withdrawn:
 *   pyd  back to draft: the PYD edits again; PP1 and PP2 evaluations are deleted
 *   pp1  back to PP1: PP1 keeps their decisions and can change them; PP2's evaluation is
 *        deleted, because it was made on top of PP1's
 *   pp2  back to PP2: PP2 keeps their decisions and can change them; PP1's stays
 * A reason is required and kept in the audit log.
 */
class ReopenEvaluation
{
    /** Which stages can be reopened from each status. */
    public const STAGES_FOR = [
        'submitted' => ['pyd'],
        'pp1_done' => ['pyd', 'pp1'],
        'pp2_done' => ['pyd', 'pp1', 'pp2'],
        'published' => ['pyd', 'pp1', 'pp2'],
    ];

    public const LABELS = [
        'pyd' => 'PYD: kembali ke draf (penilaian PP1 dan PP2 dipadam)',
        'pp1' => 'PP1: PP1 boleh mengubah semula (penilaian PP2 dipadam)',
        'pp2' => 'PP2: PP2 boleh mengubah semula',
    ];

    /** @return array<string, string> stage => label, for this evaluation's status */
    public static function optionsFor(Evaluation $evaluation): array
    {
        return array_intersect_key(self::LABELS, array_flip(self::STAGES_FOR[$evaluation->status->value] ?? []));
    }

    public function handle(Evaluation $evaluation, string $stage, string $reason): void
    {
        if (! array_key_exists($stage, self::optionsFor($evaluation))) {
            throw ValidationException::withMessages(['stage' => 'Peringkat ini tidak boleh dibuka semula bagi status semasa.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Nyatakan sebab membuka semula.']);
        }

        DB::transaction(function () use ($evaluation, $stage, $reason) {
            $recordIds = $evaluation->records()->pluck('id');
            $from = $evaluation->status;

            $clearStages = match ($stage) {
                'pyd' => [ReviewStage::Pp1, ReviewStage::Pp2, ReviewStage::Admin],
                'pp1' => [ReviewStage::Pp2, ReviewStage::Admin],
                'pp2' => [ReviewStage::Admin],
            };

            RecordReview::whereIn('record_id', $recordIds)->whereIn('stage', $clearStages)->delete();
            ComponentReview::where('evaluation_id', $evaluation->id)->whereIn('stage', $clearStages)->delete();
            $evaluation->result()->delete();

            $evaluation->update([
                ...match ($stage) {
                    'pyd' => ['status' => EvaluationStatus::Draft, 'declared_at' => null, 'submitted_at' => null, 'pp1_submitted_at' => null, 'pp2_submitted_at' => null],
                    'pp1' => ['status' => EvaluationStatus::Submitted, 'pp1_submitted_at' => null, 'pp2_submitted_at' => null],
                    'pp2' => ['status' => EvaluationStatus::Pp1Done, 'pp2_submitted_at' => null],
                },
                'published_at' => null,
                'published_by' => null,
            ]);

            AuditLog::record('evaluation.reopened', $evaluation, [
                'stage' => $stage,
                'from' => $from->value,
                'reason' => trim($reason),
            ]);
        });
    }
}
