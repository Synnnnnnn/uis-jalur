<?php

namespace App\Scoring;

use App\Enums\ReviewStage;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Builds ScoringInput from the database and runs the engine.
 *
 * As in the Python prototype, PP1 and PP2 each evaluate the whole LNPT themselves:
 *  - score($e, Pp1) : PP1's own decisions only;
 *  - score($e, Pp2) : PP2's own decisions only (PP2 sees PP1's notes, but decides afresh);
 *  - final($e)      : per component, PP1 x weight + PP2 x (1 - weight). The weight is the
 *                     cycle's pp1_weight setting, 50 by default. Bonus is not combined: the
 *                     admin approves it when publishing.
 */
final class EvaluationScorer
{
    public function __construct(private readonly ScoringEngine $engine) {}

    public function score(Evaluation $evaluation, ReviewStage $view): ScoreResult
    {
        return $this->engine->score($this->input($evaluation, $view));
    }

    /**
     * The combined mark that gets published. Usable once both PP1 and PP2 have reviewed;
     * "incomplete" lists what either of them still owes, prefixed PP1 / PP2.
     */
    public function final(Evaluation $evaluation): ScoreResult
    {
        $evaluation->loadMissing('cycle');

        $pp1 = $this->score($evaluation, ReviewStage::Pp1);
        $pp2 = $this->score($evaluation, ReviewStage::Pp2);
        $w = $evaluation->cycle->pp1Weight();
        $percent = (int) round($w * 100);

        $items = [];
        $teras = 0.0;
        $jalur = 0.0;

        foreach ($pp1->items as $code => $a) {
            $b = $pp2->items[$code];

            if ($a->group === 'B') {
                $items[$code] = new ComponentScore($code, $a->group, 0.0, $a->max, 'Bonus diluluskan oleh pentadbir semasa penerbitan', $b->acceptedCount);

                continue;
            }

            $mark = $a->mark * $w + $b->mark * (1 - $w);
            $items[$code] = new ComponentScore(
                $code, $a->group, $mark, $a->max,
                sprintf('PP1 %s × %d%% + PP2 %s × %d%%', number_format($a->mark, 2), $percent, number_format($b->mark, 2), 100 - $percent),
                $b->acceptedCount,
            );

            if (str_starts_with($a->group, 'J')) {
                $jalur += $mark;
            } else {
                $teras += $mark;
            }
        }

        return new ScoreResult(
            $items,
            $teras,
            $jalur,
            array_values(array_unique([...$pp1->warnings, ...$pp2->warnings])),
            [...array_map(fn ($i) => "PP1: {$i}", $pp1->incomplete), ...array_map(fn ($i) => "PP2: {$i}", $pp2->incomplete)],
        );
    }

    public function input(Evaluation $evaluation, ReviewStage $view = ReviewStage::Pp2): ScoringInput
    {
        if ($view === ReviewStage::Admin) {
            throw new DomainException('Pilih paparan PP1 atau PP2.');
        }

        if ($evaluation->grade === null) {
            throw new DomainException('Gred PYD belum ditetapkan.');
        }

        $evaluation->loadMissing(['cycle', 'records.reviews', 'componentReviews']);

        $grade = $evaluation->grade->value;
        $components = Component::query()->applicableTo($evaluation)->get();
        $idsByCode = $components->pluck('id', 'code');
        $recordsByComponent = $evaluation->records->groupBy('component_id');
        $componentReviews = $evaluation->componentReviews->groupBy('component_id');

        $inputs = $components->map(function (Component $component) use ($grade, $view, $idsByCode, $recordsByComponent, $componentReviews) {
            // II-B, IV-B and J2-B2 score the records of another component.
            $sourceId = $component->shares_records_of !== null
                ? $idsByCode[$component->shares_records_of]
                : $component->id;

            /** @var Collection<int, Record> $records */
            $records = $recordsByComponent->get($sourceId, collect());

            $rows = $component->criteria
                ? $this->criteriaRows($component, $records, $view)
                : $records->map(fn (Record $record) => $this->row($record, $component->id, $view))->values()->all();

            $componentReview = $this->pick($componentReviews->get($component->id, collect()), $view);

            return new ComponentInput(
                code: $component->code,
                group: $component->group_code,
                method: $component->method,
                weight: $component->weightFor($grade),
                minimum: $component->minimum_records,
                hasCriteria: (bool) $component->criteria,
                rows: $rows,
                emptyConfirmed: (bool) $componentReview?->empty_confirmed,
                overallScore: $componentReview?->overall_score,
            );
        })->values()->all();

        return new ScoringInput(
            grade: $grade,
            teachingTarget: (float) $evaluation->teaching_target,
            components: $inputs,
            settings: [
                'min_policy' => $evaluation->cycle->setting('min_policy'),
                'index_policy' => $evaluation->cycle->setting('index_policy'),
            ],
        );
    }

    /**
     * Bonus actually approved by the admin (component reviews with stage = admin), capped at
     * each bonus component's maximum. Zero unless the cycle has bonus enabled.
     */
    public function approvedBonus(Evaluation $evaluation): float
    {
        if (! $evaluation->cycle->setting('bonus_enabled')) {
            return 0.0;
        }

        $evaluation->loadMissing('componentReviews');
        $grade = $evaluation->grade->value;

        return (float) Component::query()
            ->applicableTo($evaluation)
            ->where('group_code', 'B')
            ->get()
            ->sum(function (Component $component) use ($evaluation, $grade) {
                $approved = $evaluation->componentReviews
                    ->first(fn (ComponentReview $r) => (int) $r->component_id === (int) $component->id && $r->stage === ReviewStage::Admin);

                return max(0.0, min((float) ($approved?->overall_score ?? 0), $component->weightFor($grade)));
            });
    }

    /**
     * Fixed-criteria components (I-C, V-A): one row per criterion, matched to the PYD's record
     * for that criterion by criterion_key (the criterion's position, "0", "1", ...).
     * A criterion with no record yet still appears, without a decision, so it shows as incomplete.
     */
    private function criteriaRows(Component $component, Collection $records, ReviewStage $view): array
    {
        return collect($component->criteria)->map(function (string $criterion, int $index) use ($component, $records, $view) {
            /** @var Record|null $record */
            $record = $records->firstWhere('criterion_key', (string) $index);

            return new ScoringRow(
                id: $record ? (string) $record->id : "criterion-{$index}",
                title: $criterion,
                fields: $record?->data ?? [],
                decision: $record ? $this->decision($record, $component->id, $view) : null,
            );
        })->values()->all();
    }

    private function row(Record $record, int $componentId, ReviewStage $view): ScoringRow
    {
        return new ScoringRow(
            id: (string) $record->id,
            title: $record->title ?? 'rekod',
            fields: ($record->data ?? []) + ['title' => $record->title, 'session' => $record->session],
            decision: $this->decision($record, $componentId, $view),
        );
    }

    private function decision(Record $record, int $componentId, ReviewStage $view): ?RowDecision
    {
        /** @var RecordReview|null $review */
        $review = $this->pick($record->reviews->where('component_id', $componentId), $view);

        return $review
            ? new RowDecision($review->status->value, $review->score, (string) $review->note)
            : null;
    }

    /**
     * From a set of PP1/PP2 reviews, the one made by this view's evaluator (or none yet).
     *
     * @template T of RecordReview|ComponentReview
     *
     * @param  Collection<int, T>  $reviews
     * @return T|null
     */
    private function pick(Collection $reviews, ReviewStage $view): RecordReview|ComponentReview|null
    {
        return $reviews->firstWhere('stage', $view);
    }
}
