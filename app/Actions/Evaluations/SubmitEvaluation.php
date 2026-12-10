<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\Jalur;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\Evaluation;
use App\Models\Record;
use App\Support\RecordForm;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The PYD submits their LNPT to PP1. Checks are ported from the prototype (app.py, /api/save):
 *  - jalur and a teaching-hours target inside the jalur's range;
 *  - every record has the fields the calculation needs, and evidence (text/link or a file);
 *  - no achievement counted twice (same title in TERAS and JALUR, in two JALUR components,
 *    or twice in one component, except I-A/I-B where one course appears per session).
 * After submitting, the PYD can no longer edit.
 */
class SubmitEvaluation
{
    /**
     * @throws ValidationException with every problem listed under the "submit" key
     */
    public function handle(Evaluation $evaluation): void
    {
        $errors = $this->problems($evaluation);

        if ($errors !== []) {
            throw ValidationException::withMessages(['submit' => $errors]);
        }

        $evaluation->update([
            'status' => EvaluationStatus::Submitted,
            'declared_at' => now(),
            'submitted_at' => now(),
        ]);

        AuditLog::record('evaluation.submitted', $evaluation);
    }

    /** @return list<string> */
    public function problems(Evaluation $evaluation): array
    {
        $errors = [];
        $jalur = $evaluation->jalur;

        if ($jalur === null) {
            return ['Jalur belum ditetapkan oleh HR. Hubungi HR selepas jalur dipersetujui dengan PP1.'];
        }

        ['min' => $min, 'max' => $max] = $jalur->teachingTargetRange();
        $target = $evaluation->teaching_target === null ? null : (float) $evaluation->teaching_target;

        if ($target === null || $target < $min || $target > $max) {
            $errors[] = "Sasaran jam pengajaran mesti dalam julat {$min}–{$max} jam.";
        }

        if ($jalur === Jalur::J2 && ! in_array($evaluation->impact_path, ['A', 'B'], true)) {
            $errors[] = 'Pilih laluan impak (A atau B) untuk J2-A2.';
        }

        $evaluation->loadMissing('records.attachments');
        $components = Component::query()->applicableTo($evaluation)->get();
        $records = $evaluation->records->groupBy('component_id');
        $titles = [];

        foreach ($components as $component) {
            if ($component->shares_records_of !== null || $component->criteria) {
                continue;
            }

            /** @var Record $record */
            foreach ($records->get($component->id, collect()) as $record) {
                $label = $record->title ?: 'rekod';

                foreach (RecordForm::missingForSubmission($component, $record) as $field) {
                    $errors[] = "{$component->code}: lengkapkan \"{$field}\" bagi {$label}.";
                }

                if (blank($record->evidence) && $record->attachments->isEmpty()) {
                    $errors[] = "{$component->code}: bukti diperlukan bagi {$label}.";
                }

                if ($component->isBonus()) {
                    continue;
                }

                $key = Str::of((string) $record->title)->lower()->squish()->value();
                $previous = $titles[$key] ?? null;

                if ($key !== '' && $previous !== null && $this->isDoubleCount($previous, $component->code)) {
                    $errors[] = "Potensi pengiraan berganda: {$record->title} ({$previous}, {$component->code}). Nyatakan hasil yang berbeza secara khusus.";
                }

                $titles[$key] = $component->code;
            }
        }

        return $errors;
    }

    private function isDoubleCount(string $previous, string $current): bool
    {
        $previousJalur = str_starts_with($previous, 'J');
        $currentJalur = str_starts_with($current, 'J');

        return ($previous === $current && ! in_array($current, ['I-A', 'I-B'], true))
            || $previousJalur !== $currentJalur
            || ($previousJalur && $currentJalur);
    }
}
