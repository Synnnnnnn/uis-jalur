<?php

namespace App\Filament\Resources\Staff\Schemas;

use App\Enums\Grade;
use App\Enums\Position;
use App\Enums\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class StaffForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Maklumat kakitangan')
                ->columns(2)
                ->schema([
                    TextInput::make('staff_no')
                        ->label('No. staf')
                        ->required()
                        ->maxLength(20)
                        ->unique(ignoreRecord: true)
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, 'Tanpa sifar di hadapan, contoh 132 (bukan 0132), supaya sepadan dengan data HR.'),
                    TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('E-mel')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),
                    TextInput::make('password')
                        ->label('Kata laluan')
                        ->password()
                        ->revealable()
                        ->minLength(8)
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->hintIcon(fn (string $operation) => $operation === 'edit' ? Heroicon::OutlinedQuestionMarkCircle : null, 'Biarkan kosong untuk mengekalkan kata laluan semasa.'),
                ]),

            Section::make('Jawatan')
                ->afterHeader([Icon::make(Heroicon::OutlinedQuestionMarkCircle)->color('gray')->tooltip('Gred menentukan wajaran TERAS dan JALUR. Kakitangan tanpa gred tidak akan dibuka penilaian LNPT.')])
                ->columns(2)
                ->schema([
                    Select::make('faculty_id')
                        ->label('Fakulti')
                        ->relationship('faculty', 'name')
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('department_id', null)),
                    Select::make('department_id')
                        ->label('Jabatan')
                        ->relationship(
                            'department',
                            'name',
                            modifyQueryUsing: fn (Builder $query, Get $get) => $query->where('faculty_id', $get('faculty_id')),
                        )
                        ->searchable()
                        ->preload(),
                    Select::make('grade')
                        ->label('Gred')
                        ->options(Grade::class),
                    Select::make('position')
                        ->label('Jawatan')
                        ->options(Position::class)
                        ->default(Position::Pensyarah->value)
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, 'Ketua Jabatan dan Dekan menentukan PP1/PP2: pensyarah dinilai oleh Ketua Jabatan dan Dekan, Ketua Jabatan oleh Dekan dan TNC, Dekan oleh TNC dan NC.'),
                    Select::make('role')
                        ->label('Peranan')
                        ->options(Role::class)
                        ->rules([Rule::enum(Role::class)])
                        ->required()
                        ->visible(fn (?User $record): bool => $record !== null && auth()->user()?->isAdmin() && ! $record->is(auth()->user())),
                    Toggle::make('is_active')
                        ->label('Aktif')
                        ->default(true)
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, 'Kakitangan tidak aktif tidak boleh log masuk ke panel dan tidak dibuka penilaian baharu.'),
                ]),
        ]);
    }
}
