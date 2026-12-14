<?php

namespace App\Filament\Resources\Cycles\Schemas;

use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Models\Cycle;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class CycleForm
{
    public const SCHEMES = [
        'teras_jalur_2026' => 'TERAS + JALUR (2026)',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Kitaran')
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label('Nama kitaran')
                        ->placeholder('Contoh: LNPT 2026')
                        ->required()
                        ->maxLength(255),
                    Select::make('scheme')
                        ->label('Skema pemarkahan')
                        ->options(self::SCHEMES)
                        ->default('teras_jalur_2026')
                        ->required()
                        // Changing the scheme after evaluations exist would orphan their records.
                        ->disabled(fn (?Cycle $record): bool => (bool) $record?->evaluations()->exists())
                        ->dehydrated(),
                    self::date(DatePicker::make('period_start'))
                        ->label('Tempoh pencapaian bermula')
                        ->required(),
                    self::date(DatePicker::make('period_end'))
                        ->label('Tempoh pencapaian tamat')
                        ->required()
                        ->afterOrEqual('period_start'),
                    Select::make('status')
                        ->label('Status')
                        ->options(CycleStatus::class)
                        ->default(CycleStatus::Draft)
                        ->required()
                        ->helperText('PYD, PP1 dan PP2 hanya boleh mengisi atau menilai apabila kitaran Dibuka dan dalam tempoh masing-masing.'),
                ]),

            Section::make('Tempoh pengisian dan penilaian')
                ->description('Setiap peringkat boleh bertindak dari awal tarikh dibuka hingga akhir tarikh ditutup (waktu Malaysia). Kosongkan tarikh jika tiada had. Untuk menutup awal, tukar tarikh ditutup; untuk menghentikan semua peringkat, tukar status kitaran kepada Ditutup. Tempoh boleh bertindih; bagi setiap PYD, PP2 tetap menunggu PP1 menghantar.')
                ->columns(3)
                ->schema([
                    // Grid fills row by row: opening dates, then closing dates. Whole days:
                    // a stage opens at the start of its opening day and closes at the end of its closing day.
                    self::date(DatePicker::make('pyd_opens_at')->label('PYD: dibuka')),
                    self::date(DatePicker::make('pp1_opens_at')->label('PP1: dibuka')),
                    self::date(DatePicker::make('pp2_opens_at')->label('PP2: dibuka')),
                    self::date(DatePicker::make('pyd_closes_at')->label('PYD: ditutup')),
                    self::date(DatePicker::make('pp1_closes_at')->label('PP1: ditutup')),
                    self::date(DatePicker::make('pp2_closes_at')->label('PP2: ditutup')),
                ]),

            Section::make('Dasar pemarkahan')
                ->description('Andaian prototaip yang belum disahkan secara rasmi oleh UIS. Tidak boleh diubah selepas sebarang keputusan diterbitkan.')
                ->columns(2)
                ->disabled(fn (?Cycle $record): bool => (bool) $record?->evaluations()->where('status', EvaluationStatus::Published)->exists())
                ->schema([
                    self::setting(TextInput::make('settings.pp1_weight'))
                        ->label('Wajaran PP1 dalam markah akhir')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('%')
                        ->required()
                        ->helperText(fn (Get $get): string => 'PP2: '.(100 - (int) $get('settings.pp1_weight')).'%. Markah akhir setiap komponen = PP1 × wajaran + PP2 × baki. Dokumen rasmi belum menetapkan nisbah; lalai 50:50.'),
                    self::setting(Toggle::make('settings.combine_confirmed'))
                        ->label('Wajaran PP1/PP2 disahkan')
                        ->helperText('Keputusan tidak boleh diterbitkan selagi belum disahkan.'),
                    self::setting(Select::make('settings.min_policy'))
                        ->label('Aktiviti JALUR di bawah minimum')
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->options([
                            'warn' => 'Amaran sahaja',
                            'factor' => 'Kurangkan markah',
                        ])
                        ->required()
                        ->helperText('Amaran mengekalkan markah. Pengurangan menggunakan nisbah bilangan sah kepada minimum.'),
                    self::setting(Select::make('settings.index_policy'))
                        ->label('J2-B2 syarat indeksasi')
                        ->native(false)
                        ->selectablePlaceholder(false)
                        ->options([
                            'count' => 'Nisbah bilangan',
                            'category' => 'Had kategori',
                        ])
                        ->required()
                        ->helperText('Nisbah bilangan menggunakan formula asal. Had kategori mengira lebihan Scopus/WoS/ERA ×2.'),
                    self::setting(Toggle::make('settings.bonus_enabled'))
                        ->label('Aktifkan bonus')
                        ->helperText('Tiada rubrik bonus rasmi yang lengkap. Jika dimatikan, cadangan bonus penilai tidak dikira.'),
                    self::setting(Toggle::make('settings.rules_confirmed'))
                        ->label('Dasar pemarkahan disahkan')
                        ->helperText('Mengesahkan dasar di atas untuk kitaran ini. Keputusan tidak boleh diterbitkan selagi belum disahkan.'),
                ]),
        ]);
    }

    /**
     * A field stored in the cycle's settings JSON. New cycles start from the defaults, and a
     * cycle saved before a setting existed shows the default instead of an empty value (an
     * empty switch would otherwise be saved as "off" and close that stage by accident).
     */
    private static function setting(Field $field): Field
    {
        $key = str($field->getName())->after('settings.')->value();
        $default = Cycle::DEFAULT_SETTINGS[$key];

        return $field
            ->default($default)
            ->formatStateUsing(fn ($state) => $state ?? $default);
    }

    /** Dates only, shown as dd/mm/yyyy whatever the browser's language. */
    private static function date(DatePicker $picker): DatePicker
    {
        return $picker->native(false)->displayFormat('d/m/Y')->closeOnDateSelection();
    }
}
