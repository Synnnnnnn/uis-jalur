<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Actions\ExportSetupAction;
use App\Filament\Actions\ImportSetupAction;
use App\Filament\Resources\Departments\DepartmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDepartments extends ManageRecords
{
    protected static string $resource = DepartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportSetupAction::make('Jabatan'),
            ExportSetupAction::make('Jabatan'),
            CreateAction::make()->after(fn (ManageRecords $livewire) => $livewire->dispatch('refresh-sidebar')),
        ];
    }
}
