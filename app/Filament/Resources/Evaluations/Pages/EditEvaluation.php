<?php

namespace App\Filament\Resources\Evaluations\Pages;

use App\Filament\Resources\Evaluations\EvaluationResource;
use App\Models\AuditLog;
use Filament\Resources\Pages\EditRecord;

class EditEvaluation extends EditRecord
{
    protected static string $resource = EvaluationResource::class;

    protected function afterSave(): void
    {
        $changes = array_diff_key($this->record->getChanges(), ['updated_at' => true]);

        if ($changes !== []) {
            AuditLog::record('evaluation.updated', $this->record, $changes);
        }
    }
}
