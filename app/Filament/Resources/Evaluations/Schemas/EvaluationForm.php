<?php

namespace App\Filament\Resources\Evaluations\Schemas;

use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\Position;
use App\Models\Evaluation;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class EvaluationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pegawai yang dinilai (PYD)')
                ->columns(2)
                ->schema([
                    Select::make('cycle_id')
                        ->label('Kitaran')
                        ->relationship('cycle', 'title')
                        ->preload()
                        ->required()
                        ->disabled(fn (string $operation): bool => $operation === 'edit'),
                    Select::make('user_id')
                        ->label('PYD')
                        ->relationship('pyd', 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
                        ->getOptionLabelFromRecordUsing(fn (User $record): string => self::staffLabel($record))
                        ->searchable(['name', 'staff_no'])
                        ->required()
                        ->disabled(fn (string $operation): bool => $operation === 'edit')
                        // One evaluation per PYD per cycle.
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('cycle_id', $get('cycle_id')))
                        ->validationMessages(['unique' => 'PYD ini sudah mempunyai penilaian dalam kitaran ini.'])
                        ->live()
                        // Snapshot grade and position from the staff record (can still be corrected).
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $staff = $state ? User::find($state) : null;
                            $set('grade', $staff?->grade?->value);
                            $set('position', $staff?->position);
                        }),
                    Select::make('grade')
                        ->label('Gred (untuk kitaran ini)')
                        ->options(Grade::class)
                        ->required()
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, 'Disalin daripada rekod kakitangan. Menentukan wajaran setiap komponen.'),
                    Select::make('position')
                        ->label('Jawatan (untuk kitaran ini)')
                        // Same list as the staff record; an older free-text value is kept selectable.
                        ->options(function (Get $get): array {
                            $options = collect(Position::cases())->mapWithKeys(fn (Position $p) => [$p->value => $p->getLabel()])->all();
                            $current = $get('position');

                            if (filled($current) && ! array_key_exists($current, $options)) {
                                $options[$current] = $current;
                            }

                            return $options;
                        })
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, 'Disalin daripada rekod kakitangan. Dipaparkan pada slip keputusan.'),
                ]),

            Section::make('Jalur')
                ->afterHeader([Icon::make(Heroicon::OutlinedQuestionMarkCircle)->color('gray')->tooltip('Ditetapkan oleh HR mengikut persetujuan awal tahun antara PYD dan PP1 (PPP). PYD tidak boleh menukarnya.')])
                ->columns(2)
                // Like the evaluators: fixed once the PYD has submitted (reopen to PYD to change it).
                ->disabled(fn (?Evaluation $record): bool => $record !== null && $record->status !== EvaluationStatus::Draft)
                ->schema([
                    Select::make('jalur')
                        ->label('Jalur')
                        ->options(Jalur::class)
                        ->live()
                        ->helperText(function (?Evaluation $record): ?string {
                            $count = $record?->jalur ? $record->records()
                                ->whereHas('component', fn ($q) => $q->where('group_code', $record->jalur->value))
                                ->count() : 0;

                            return $count > 0
                                ? "PYD sudah ada {$count} rekod dalam {$record->jalur->value}. Jika jalur ditukar, rekod itu disembunyikan dan tidak dikira (tidak dipadam)."
                                : null;
                        }),
                    TextInput::make('teaching_target')
                        ->label('Sasaran jam pengajaran (I-A)')
                        ->requiredWith('jalur')
                        ->numeric()
                        ->minValue(fn (Get $get): ?int => self::jalur($get('jalur'))?->teachingTargetRange()['min'])
                        ->maxValue(fn (Get $get): ?int => self::jalur($get('jalur'))?->teachingTargetRange()['max'])
                        ->hintIcon(Heroicon::OutlinedQuestionMarkCircle, function (Get $get): string {
                            $range = self::jalur($get('jalur'))?->teachingTargetRange();

                            return $range ? "Julat bagi jalur ini: {$range['min']}–{$range['max']} jam." : 'Pilih jalur dahulu untuk melihat julat.';
                        }),
                ]),

            Section::make('Pegawai penilai')
                ->afterHeader([Icon::make(Heroicon::OutlinedQuestionMarkCircle)->color('gray')->tooltip('Ditetapkan oleh HR (pentadbir buat masa ini). Contoh: pensyarah → PP1 Ketua Jabatan, PP2 Dekan.')])
                ->columns(2)
                // The prototype rule: evaluators can only change while the evaluation is still a draft.
                ->disabled(fn (?Evaluation $record): bool => $record !== null && $record->status !== EvaluationStatus::Draft)
                ->schema([
                    self::evaluatorSelect('pp1_id', 'pp1', 'PP1 (Pegawai Penilai Pertama)')
                        ->different('user_id'),
                    self::evaluatorSelect('pp2_id', 'pp2', 'PP2 (Pegawai Penilai Kedua)')
                        ->different('user_id')
                        ->different('pp1_id'),
                ]),
        ]);
    }

    public static function evaluatorSelect(string $field, string $relationship, string $label): Select
    {
        return Select::make($field)
            ->label($label)
            ->relationship($relationship, 'name', modifyQueryUsing: fn (Builder $query) => $query->where('is_active', true))
            ->getOptionLabelFromRecordUsing(fn (User $record): string => self::staffLabel($record))
            ->searchable(['name', 'staff_no'])
            ->validationMessages(['different' => 'PYD, PP1 dan PP2 mestilah orang yang berbeza.']);
    }

    public static function staffLabel(User $staff): string
    {
        return trim("{$staff->staff_no} · {$staff->name}".($staff->position ? " ({$staff->position})" : ''));
    }

    /** The jalur select may hold a string or an enum, depending on where the state came from. */
    public static function jalur(mixed $state): ?Jalur
    {
        return $state instanceof Jalur ? $state : (is_string($state) ? Jalur::tryFrom($state) : null);
    }
}
