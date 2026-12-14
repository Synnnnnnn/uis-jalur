<?php

namespace App\Filament\Resources\Staff\Tables;

use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\User;
use App\Support\DemoDataset;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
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
                SelectFilter::make('faculty_id')->label('Fakulti')->relationship('faculty', 'name'),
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
                // role is not mass-assignable on purpose; only an admin changes it, here, explicitly.
                // Nobody changes their own role, so the last admin can't lock themselves out.
                Action::make('changeRole')
                    ->label('Tukar peranan')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('gray')
                    ->visible(fn (User $record): bool => ! DemoDataset::active() && auth()->user()?->isAdmin() && ! $record->is(auth()->user()))
                    ->fillForm(fn (User $record): array => ['role' => $record->role])
                    ->schema([
                        Select::make('role')
                            ->label('Peranan')
                            ->options(Role::class)
                            ->required()
                            ->helperText('HR: kitaran, gred, PP1/PP2, markah dan penerbitan. Pentadbir: semua itu, serta data, integrasi, log dan peranan. Kakitangan: halaman e-LNPT sahaja.'),
                    ])
                    ->modalSubmitActionLabel('Simpan')
                    ->action(function (User $record, array $data): void {
                        abort_if(DemoDataset::active(), 403);
                        $old = $record->role;
                        $record->role = Role::from($data['role'] instanceof Role ? $data['role']->value : $data['role']);
                        $record->save();

                        AuditLog::record('staff.role_changed', $record, ['from' => $old?->value, 'to' => $record->role->value]);
                    }),
            ]);
    }
}
