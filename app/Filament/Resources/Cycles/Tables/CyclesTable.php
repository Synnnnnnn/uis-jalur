<?php

namespace App\Filament\Resources\Cycles\Tables;

use App\Actions\Evaluations\OpenEvaluation;
use App\Filament\Resources\Cycles\Schemas\CycleForm;
use App\Models\Cycle;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CyclesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Kitaran')->searchable()->sortable(),
                TextColumn::make('scheme')
                    ->label('Skema')
                    ->formatStateUsing(fn (string $state): string => CycleForm::SCHEMES[$state] ?? $state),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('period_start')->label('Mula')->date('d/m/Y')->sortable(),
                TextColumn::make('period_end')->label('Tamat')->date('d/m/Y'),
                TextColumn::make('evaluations_count')->label('Penilaian')->counts('evaluations'),
            ])
            ->defaultSort('period_start', 'desc')
            ->recordActions([
                EditAction::make(),
                Action::make('openEvaluations')
                    ->label('Buka penilaian')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->requiresConfirmation()
                    ->modalHeading('Buka penilaian untuk semua kakitangan akademik?')
                    ->modalDescription('Satu penilaian dibuka bagi setiap kakitangan aktif yang mempunyai gred. PP1 dan PP2 dicadangkan mengikut jawatan (Ketua Jabatan, Dekan, TNC, NC); LNPT sedia ada yang belum ada PP1 atau PP2 turut diisi. Penilai yang telah ditetapkan tidak diubah, dan boleh ditukar di menu Penilaian.')
                    ->action(function (Cycle $record): void {
                        $opener = app(OpenEvaluation::class);
                        $created = $opener->forAllActiveStaff($record);
                        $filled = $opener->fillMissingEvaluators($record);
                        $missing = $record->evaluations()->where(fn ($q) => $q->whereNull('pp1_id')->orWhereNull('pp2_id'))->count();

                        Notification::make()
                            ->title("{$created} penilaian baharu dibuka")
                            ->body(collect([
                                $filled ? "PP1/PP2 diisi bagi {$filled} LNPT sedia ada." : null,
                                $missing ? "{$missing} LNPT masih tiada PP1 atau PP2 (tiada pemegang jawatan yang sepadan) — tetapkan di menu Penilaian." : null,
                            ])->filter()->implode(' ') ?: null)
                            ->{$missing ? 'warning' : 'success'}()
                            ->send();
                    }),
            ]);
    }
}
