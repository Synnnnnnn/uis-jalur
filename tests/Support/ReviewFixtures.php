<?php

namespace Tests\Support;

use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use App\Enums\ScoringMethod;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Models\User;

/**
 * Test helper: record a complete PP1 or PP2 review straight into the database (every record
 * Sah, judgement components scored, empty components confirmed) and mark that stage submitted.
 * The review page itself is tested in ReviewTest; this is for tests that need a reviewed LNPT.
 */
final class ReviewFixtures
{
    public static function complete(Evaluation $evaluation, ReviewStage $stage, User $reviewer, int $score = 4): void
    {
        $components = Component::query()->applicableTo($evaluation)->get();

        foreach ($components as $component) {
            $sourceId = $component->shares_records_of
                ? $components->firstWhere('code', $component->shares_records_of)->id
                : $component->id;
            $records = Record::where('evaluation_id', $evaluation->id)->where('component_id', $sourceId)->get();

            if ($records->isEmpty()) {
                if (! $component->isBonus()) {
                    ComponentReview::updateOrCreate(
                        ['evaluation_id' => $evaluation->id, 'component_id' => $component->id, 'stage' => $stage],
                        ['reviewer_id' => $reviewer->id, 'empty_confirmed' => true],
                    );
                }

                continue;
            }

            foreach ($records as $record) {
                RecordReview::updateOrCreate(
                    ['record_id' => $record->id, 'component_id' => $component->id, 'stage' => $stage],
                    [
                        'reviewer_id' => $reviewer->id,
                        'status' => ReviewStatus::Valid,
                        'score' => $component->method === ScoringMethod::Average ? $score : null,
                    ],
                );
            }

            if ($component->method === ScoringMethod::Impact) {
                ComponentReview::updateOrCreate(
                    ['evaluation_id' => $evaluation->id, 'component_id' => $component->id, 'stage' => $stage],
                    ['reviewer_id' => $reviewer->id, 'overall_score' => 3],
                );
            }
        }

        $evaluation->update($stage === ReviewStage::Pp1
            ? ['status' => EvaluationStatus::Pp1Done, 'pp1_submitted_at' => now()]
            : ['status' => EvaluationStatus::Pp2Done, 'pp2_submitted_at' => now()]);
    }
}
