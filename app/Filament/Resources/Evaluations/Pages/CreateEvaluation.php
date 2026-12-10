<?php

namespace App\Filament\Resources\Evaluations\Pages;

use App\Actions\Evaluations\OpenEvaluation;
use App\Enums\EvaluationStatus;
use App\Filament\Resources\Evaluations\EvaluationResource;
use App\Models\AuditLog;
use Filament\Resources\Pages\CreateRecord;

class CreateEvaluation extends CreateRecord
{
    protected static string $resource = EvaluationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = EvaluationStatus::Draft;

        return $data;
    }

    protected function afterCreate(): void
    {
        // Same setup as opening evaluations in bulk: one record per fixed criterion (I-C, V-A).
        app(OpenEvaluation::class)->ensureCriteriaRecords($this->record);

        AuditLog::record('evaluation.opened', $this->record, [
            'pp1_id' => $this->record->pp1_id,
            'pp2_id' => $this->record->pp2_id,
        ]);
    }
}
