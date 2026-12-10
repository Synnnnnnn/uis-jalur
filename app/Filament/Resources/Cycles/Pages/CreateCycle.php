<?php

namespace App\Filament\Resources\Cycles\Pages;

use App\Filament\Resources\Cycles\CycleResource;
use App\Models\AuditLog;
use Filament\Resources\Pages\CreateRecord;

class CreateCycle extends CreateRecord
{
    protected static string $resource = CycleResource::class;

    protected function afterCreate(): void
    {
        AuditLog::record('cycle.created', $this->record);
    }
}
