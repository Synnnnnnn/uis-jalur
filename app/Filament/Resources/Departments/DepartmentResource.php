<?php

namespace App\Filament\Resources\Departments;

use App\Filament\Navigation\SetupNavigation;
use App\Filament\Resources\Concerns\PreviewsDemoDataset;
use App\Filament\Resources\Departments\Pages\ManageDepartments;
use App\Models\Department;
use App\Models\Faculty;
use App\Support\DemoDataset;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class DepartmentResource extends Resource
{
    use PreviewsDemoDataset;

    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Organisasi';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'jabatan';

    protected static ?string $pluralModelLabel = 'jabatan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return ! DemoDataset::active() && parent::canCreate() && Faculty::query()->exists();
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        return DemoDataset::query(Faculty::class)->exists()
            ? $items
            : SetupNavigation::disable($items, 'Tambah fakulti terlebih dahulu.');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('faculty_id')
                ->label('Fakulti')
                ->relationship('faculty', 'name')
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('code')
                ->label('Kod')
                ->required()
                ->maxLength(20)
                // Department codes only need to be unique within their faculty.
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('faculty_id', $get('faculty_id'))),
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
                TextColumn::make('faculty.code')->label('Fakulti')->sortable(),
                TextColumn::make('code')->label('Kod')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('staff_count')->label('Kakitangan')->counts('staff'),
            ])
            ->defaultSort('code')
            ->filters([
                SelectFilter::make('faculty_id')
                    ->label('Fakulti')
                    ->options(fn (): array => DemoDataset::query(Faculty::class)->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->after(fn (ManageDepartments $livewire) => $livewire->dispatch('refresh-sidebar')), // staff keep their records
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDepartments::route('/'),
        ];
    }
}
