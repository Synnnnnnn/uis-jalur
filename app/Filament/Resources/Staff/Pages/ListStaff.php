<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Filament\Actions\ExportSetupAction;
use App\Filament\Actions\ImportSetupAction;
use App\Filament\Resources\Staff\StaffResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListStaff extends ListRecords
{
    protected static string $resource = StaffResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImportSetupAction::make('Kakitangan'),
            ExportSetupAction::make('Kakitangan'),
            CreateAction::make(),
        ];
    }
}
