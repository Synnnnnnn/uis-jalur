<?php

namespace App\Filament\Resources\Faculties;

use App\Filament\Resources\Concerns\PreviewsDemoDataset;
use App\Filament\Resources\Faculties\Pages\ManageFaculties;
use App\Models\Faculty;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class FacultyResource extends Resource
{
    use PreviewsDemoDataset;

    protected static ?string $model = Faculty::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Organisasi';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'fakulti';

    protected static ?string $pluralModelLabel = 'fakulti';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kod')
                ->required()
                ->maxLength(20)
                ->unique(ignoreRecord: true),
            TextInput::make('name')
                ->label('Nama')
                ->required()
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kod')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('departments_count')->label('Jabatan')->counts('departments'),
                TextColumn::make('staff_count')->label('Kakitangan')->counts('staff'),
            ])
            ->defaultSort('code')
            ->recordActions([
                EditAction::make(),
                // A faculty that still has departments or staff can't be deleted.
                DeleteAction::make()
                    ->hidden(fn (Faculty $record): bool => $record->departments()->exists() || $record->staff()->exists())
                    ->after(fn (ManageFaculties $livewire) => $livewire->dispatch('refresh-sidebar')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFaculties::route('/'),
        ];
    }
}
