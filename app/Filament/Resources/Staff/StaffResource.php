<?php

namespace App\Filament\Resources\Staff;

use App\Filament\Navigation\SetupNavigation;
use App\Filament\Resources\Concerns\PreviewsDemoDataset;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\EditStaff;
use App\Filament\Resources\Staff\Pages\ListStaff;
use App\Filament\Resources\Staff\Schemas\StaffForm;
use App\Filament\Resources\Staff\Tables\StaffTable;
use App\Models\Department;
use App\Models\User;
use App\Support\DemoDataset;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Staff = the users table. Later filled from the HR system; admin maintains it for now.
 */
class StaffResource extends Resource
{
    use PreviewsDemoDataset;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Organisasi';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'kakitangan';

    protected static ?string $pluralModelLabel = 'kakitangan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return ! DemoDataset::active() && parent::canCreate() && Department::query()->exists();
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        return DemoDataset::query(Department::class)->exists()
            ? $items
            : SetupNavigation::disable($items, 'Tambah jabatan terlebih dahulu.');
    }

    public static function form(Schema $schema): Schema
    {
        return StaffForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StaffTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaff::route('/'),
            'create' => CreateStaff::route('/create'),
            'edit' => EditStaff::route('/{record}/edit'),
        ];
    }
}
