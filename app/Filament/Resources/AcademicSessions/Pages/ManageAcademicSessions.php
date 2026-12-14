<?php

namespace App\Filament\Resources\AcademicSessions\Pages;

use App\Filament\Actions\ExportSetupAction;
use App\Filament\Actions\ImportSetupAction;
use App\Filament\Resources\AcademicSessions\AcademicSessionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAcademicSessions extends ManageRecords
{
    protected static string $resource = AcademicSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportSetupAction::make('Sesi Akademik'),
            ExportSetupAction::make('Sesi Akademik'),
            CreateAction::make()->after(fn (ManageRecords $livewire) => $livewire->dispatch('refresh-sidebar')),
        ];
    }
}
