<?php

namespace App\Filament\Resources\Cycles\Pages;

use App\Filament\Resources\Cycles\CycleResource;
use App\Models\AuditLog;
use App\Models\Cycle;
use Filament\Resources\Pages\EditRecord;

class EditCycle extends EditRecord
{
    protected static string $resource = CycleResource::class;

    /** Show the default policy for any setting the cycle doesn't store yet. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['settings'] = array_merge(Cycle::DEFAULT_SETTINGS, $data['settings'] ?? []);

        return $data;
    }

    protected function afterSave(): void
    {
        AuditLog::record('cycle.updated', $this->record, ['changed' => array_keys($this->record->getChanges())]);
    }
}
