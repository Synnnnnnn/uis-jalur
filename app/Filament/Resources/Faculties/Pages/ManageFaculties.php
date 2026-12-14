<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Filament\Actions\ExportSetupAction;
use App\Filament\Actions\ImportSetupAction;
use App\Filament\Resources\Faculties\FacultyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageFaculties extends ManageRecords
{
    protected static string $resource = FacultyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportSetupAction::make('Fakulti'),
            ExportSetupAction::make('Fakulti'),
            CreateAction::make()->after(fn (ManageRecords $livewire) => $livewire->dispatch('refresh-sidebar')),
        ];
    }
}
