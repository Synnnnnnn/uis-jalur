<?php

namespace App\Filament\Resources\AcademicSessions;

use App\Filament\Resources\AcademicSessions\Pages\ManageAcademicSessions;
use App\Filament\Resources\Concerns\PreviewsDemoDataset;
use App\Models\AcademicSession;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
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

/**
 * Academic sessions copied from SP3. Lecturers pick from these in the "Sesi" field of
 * I-A, I-B and J1 (only sessions whose dates overlap the LNPT cycle are offered).
 */
class AcademicSessionResource extends Resource
{
    use PreviewsDemoDataset;

    protected static ?string $model = AcademicSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'sesi akademik';

    protected static ?string $pluralModelLabel = 'sesi akademik';

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')
                ->label('Kod sesi')
                ->helperText('Contoh: 261, 262, 2261')
                ->required()
                ->maxLength(20)
                // Same code may exist once per programme type.
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('programme_type', (string) $get('programme_type'))),
            TextInput::make('programme_type')
                ->label('Jenis program')
                ->maxLength(100)
                ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),
            TextInput::make('academic_year')->label('Tahun akademik')->placeholder('2026/2027')->maxLength(50),
            TextInput::make('term')->label('Semester')->numeric()->minValue(1)->maxValue(3),
            DatePicker::make('start_date')->label('Tarikh mula')->required(),
            DatePicker::make('end_date')->label('Tarikh tamat')->required()->afterOrEqual('start_date'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('academic_year')->label('Tahun akademik')->sortable(),
                TextColumn::make('term')->label('Semester')->formatStateUsing(fn ($state) => "Semester {$state}")->sortable(),
                TextColumn::make('code')->label('Kod')->searchable()->sortable(),
                TextColumn::make('programme_type')->label('Jenis program')->badge()->color('gray')->searchable(),
                TextColumn::make('start_date')->label('Mula')->date('d/m/Y')->sortable(),
                TextColumn::make('end_date')->label('Tamat')->date('d/m/Y')->sortable(),
            ])
            ->defaultSort('start_date', 'desc')
            ->filters([
                SelectFilter::make('programme_type')
                    ->label('Jenis program')
                    ->options(fn () => AcademicSession::query()->where('programme_type', '!=', '')
                        ->distinct()->orderBy('programme_type')->pluck('programme_type', 'programme_type')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn (ManageAcademicSessions $livewire) => $livewire->dispatch('refresh-sidebar')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAcademicSessions::route('/'),
        ];
    }
}
