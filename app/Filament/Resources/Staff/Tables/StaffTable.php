<?php

namespace App\Filament\Resources\Staff\Tables;

use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\Role;
use App\Models\Cycle;
use App\Models\Faculty;
use App\Models\User;
use App\Support\DemoDataset;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaffTable
{
    public static function configure(Table $table): Table
    {
        // Jalur is chosen per evaluation (it can change every cycle), so show the newest cycle's.
        $cycle = DemoDataset::query(Cycle::class)->latest('period_start')->first();

        return $table
            // Load only each lecturer's evaluation in that cycle, in one query for the whole page.
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'evaluations' => fn ($q) => $q->where('cycle_id', $cycle?->id),
            ]))
            ->columns([
                TextColumn::make('staff_no')->label('No. staf')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mel')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('faculty.code')->label('Fakulti')->sortable(),
                TextColumn::make('department.name')->label('Jabatan')->toggleable(),
                TextColumn::make('grade')->label('Gred')->badge()->sortable(),
                TextColumn::make('current_jalur')
                    ->label($cycle ? "Jalur ({$cycle->title})" : 'Jalur')
                    ->state(function (User $record): ?string {
                        $evaluation = $record->evaluations->first();

                        return match (true) {
                            $evaluation === null => null,          // no LNPT opened for them in this cycle
                            $evaluation->jalur === null => 'Belum pilih',
                            default => $evaluation->jalur->value,
                        };
                    })
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'Belum pilih' ? 'warning' : 'primary')
                    ->tooltip(fn (?string $state): ?string => Jalur::tryFrom((string) $state)?->label())
                    ->placeholder($cycle ? 'Belum dibuka' : 'Tiada kitaran'),
                TextColumn::make('position')->label('Jawatan')->toggleable(),
                TextColumn::make('role')->label('Peranan')->badge()->sortable(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('faculty_id')
                    ->label('Fakulti')
                    ->options(fn (): array => DemoDataset::query(Faculty::class)->orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('grade')->label('Gred')->options(Grade::class),
                SelectFilter::make('current_jalur')
                    ->label($cycle ? "Jalur ({$cycle->title})" : 'Jalur')
                    ->options(Jalur::class)
                    ->query(fn (Builder $query, array $data) => blank($data['value'])
                        ? $query
                        : $query->whereHas('evaluations', fn ($q) => $q
                            ->where('cycle_id', $cycle?->id)
                            ->where('jalur', $data['value']))),
                TernaryFilter::make('is_active')->label('Aktif'),
                SelectFilter::make('role')->label('Peranan')->options(Role::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
