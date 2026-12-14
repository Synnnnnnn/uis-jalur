<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Navigation\SetupNavigation;
use App\Filament\Resources\Concerns\PreviewsDemoDataset;
use App\Filament\Resources\Courses\Pages\ManageCourses;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Faculty;
use App\Support\DemoDataset;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Course catalogue copied from SP3. Suggested to lecturers in the course field of I-A and I-B.
 */
class CourseResource extends Resource
{
    use PreviewsDemoDataset;

    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'kursus';

    protected static ?string $pluralModelLabel = 'kursus';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return ! DemoDataset::active() && parent::canCreate() && AcademicSession::query()->exists();
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        return DemoDataset::query(AcademicSession::class)->exists()
            ? $items
            : SetupNavigation::disable($items, 'Tambah sesi akademik terlebih dahulu.');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kod kursus')
                ->required()
                ->maxLength(100)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (?string $state): string => strtoupper(trim((string) $state))),
            TextInput::make('name')->label('Nama kursus')->required()->maxLength(255),
            TextInput::make('credit_hours')->label('Jam kredit')->numeric()->minValue(0)->maxValue(20),
            Select::make('faculty_id')->label('Fakulti')->relationship('faculty', 'name')->searchable()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Kursus')->searchable()->sortable()->wrap(),
                TextColumn::make('code')->label('Kod')->searchable()->sortable(),
                TextColumn::make('credit_hours')->label('Jam kredit')->sortable(),
                TextColumn::make('faculty.name')->label('Fakulti')->toggleable(),
            ])
            ->defaultSort('code')
            ->filters([
                SelectFilter::make('faculty_id')
                    ->label('Fakulti')
                    ->options(fn (): array => DemoDataset::query(Faculty::class)->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCourses::route('/'),
        ];
    }
}
