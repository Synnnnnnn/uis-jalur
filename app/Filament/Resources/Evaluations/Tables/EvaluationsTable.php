<?php

namespace App\Filament\Resources\Evaluations\Tables;

use App\Actions\Evaluations\PublishEvaluation;
use App\Actions\Evaluations\ReopenEvaluation;
use App\Enums\EvaluationStatus;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Filament\Resources\Evaluations\Schemas\EvaluationForm;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\User;
use App\Scoring\EvaluationScorer;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class EvaluationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('cycle.title')->label('Kitaran')->sortable()->toggleable(),
                TextColumn::make('pyd.staff_no')->label('No. staf')->searchable(),
                TextColumn::make('pyd.name')->label('PYD')->searchable()->sortable(),
                TextColumn::make('pyd.faculty.code')->label('Fakulti')->toggleable(),
                TextColumn::make('grade')->label('Gred')->badge(),
                TextColumn::make('jalur')->label('Jalur')->badge()->placeholder('Belum dipilih'),
                TextColumn::make('pp1.name')->label('PP1')->placeholder('Belum ditetapkan'),
                TextColumn::make('pp2.name')->label('PP2')->placeholder('Belum ditetapkan'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('result.total')->label('Markah akhir')->numeric(2)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('cycle_id')->label('Kitaran')->relationship('cycle', 'title'),
                SelectFilter::make('status')->label('Status')->options(EvaluationStatus::class),
                SelectFilter::make('jalur')->label('Jalur')->options(Jalur::class),
                Filter::make('missing_evaluators')
                    ->label('PP1 atau PP2 belum ditetapkan')
                    ->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('pp1_id')->orWhereNull('pp2_id'))),
            ])
            ->recordActions([
                EditAction::make(),
                self::publishAction(),
                Action::make('slip')
                    ->label('Slip')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->visible(fn (Evaluation $record): bool => $record->status === EvaluationStatus::Published)
                    ->url(fn (Evaluation $record): string => route('lnpt.slip', $record))
                    ->openUrlInNewTab(),
                self::reopenAction(),
            ])
            ->toolbarActions([
                // Publish many at once when no bonus needs approving (each one is still checked).
                BulkAction::make('publishMany')
                    ->label('Terbitkan keputusan')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Hanya LNPT berstatus "Menunggu penerbitan" diterbitkan. LNPT yang mempunyai cadangan bonus perlu diterbitkan satu persatu.')
                    ->action(function (Collection $records): void {
                        $published = 0;
                        $skipped = [];

                        foreach ($records as $evaluation) {
                            /** @var Evaluation $evaluation */
                            if (self::hasBonusProposal($evaluation)) {
                                $skipped[] = "{$evaluation->pyd->name}: ada cadangan bonus";

                                continue;
                            }

                            try {
                                app(PublishEvaluation::class)->handle($evaluation, auth()->user());
                                $published++;
                            } catch (ValidationException $e) {
                                $skipped[] = $evaluation->pyd->name.': '.collect($e->errors())->flatten()->first();
                            }
                        }

                        Notification::make()
                            ->title("{$published} keputusan diterbitkan".($skipped ? ', '.count($skipped).' dilangkau' : ''))
                            ->body($skipped ? implode("\n", array_slice($skipped, 0, 8)) : null)
                            ->{$published ? 'success' : 'warning'}()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),

                // A Dean is usually PP2 for a whole faculty: assign evaluators to many PYDs at once.
                // HR records the jalur agreed between each PYD and their PP1 (PPP) at the start of the year.
                BulkAction::make('assignJalur')
                    ->label('Tetapkan jalur')
                    ->icon(Heroicon::OutlinedMap)
                    ->modalDescription('Jalur yang dipersetujui antara PYD dan PP1 (PPP). Hanya LNPT berstatus Draf dikemas kini.')
                    ->schema([
                        Select::make('jalur')
                            ->label('Jalur')
                            ->options(Jalur::class)
                            ->required()
                            ->live(),
                        TextInput::make('teaching_target')
                            ->label('Sasaran jam pengajaran (I-A)')
                            ->numeric()
                            ->required()
                            ->minValue(fn ($get): ?int => EvaluationForm::jalur($get('jalur'))?->teachingTargetRange()['min'])
                            ->maxValue(fn ($get): ?int => EvaluationForm::jalur($get('jalur'))?->teachingTargetRange()['max'])
                            ->helperText('Sama untuk semua yang dipilih; boleh diubah seorang demi seorang selepas ini.'),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $updated = 0;
                        $skipped = 0;

                        foreach ($records as $evaluation) {
                            /** @var Evaluation $evaluation */
                            if ($evaluation->status !== EvaluationStatus::Draft) {
                                $skipped++;

                                continue;
                            }

                            $evaluation->update(['jalur' => $data['jalur'], 'teaching_target' => $data['teaching_target']]);
                            AuditLog::record('evaluation.jalur_assigned', $evaluation, ['jalur' => $evaluation->jalur->value, 'teaching_target' => $data['teaching_target']]);
                            $updated++;
                        }

                        Notification::make()
                            ->title("Jalur ditetapkan bagi {$updated} LNPT".($skipped ? ", {$skipped} dilangkau" : ''))
                            ->body($skipped ? 'Dilangkau: LNPT yang telah dihantar. Buka semula ke peringkat PYD untuk menukar jalurnya.' : null)
                            ->{$skipped ? 'warning' : 'success'}()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),

                BulkAction::make('assignEvaluators')
                    ->label('Tetapkan PP1 / PP2')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->schema([
                        Select::make('pp1_id')
                            ->label('PP1')
                            ->options(fn (): array => self::staffOptions())
                            ->searchable()
                            ->helperText('Kosongkan untuk tidak mengubah PP1.'),
                        Select::make('pp2_id')
                            ->label('PP2')
                            ->options(fn (): array => self::staffOptions())
                            ->searchable()
                            ->helperText('Kosongkan untuk tidak mengubah PP2.'),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $updated = 0;
                        $skipped = 0;

                        foreach ($records as $evaluation) {
                            /** @var Evaluation $evaluation */
                            $changes = array_filter([
                                'pp1_id' => $data['pp1_id'] ?? null,
                                'pp2_id' => $data['pp2_id'] ?? null,
                            ]);
                            $pp1 = $changes['pp1_id'] ?? $evaluation->pp1_id;
                            $pp2 = $changes['pp2_id'] ?? $evaluation->pp2_id;

                            // Only drafts can change evaluators, and nobody may evaluate themselves.
                            $selfOrSame = in_array((int) $evaluation->user_id, [(int) $pp1, (int) $pp2], true)
                                || ($pp1 !== null && $pp2 !== null && (int) $pp1 === (int) $pp2);

                            if ($changes === [] || $evaluation->status !== EvaluationStatus::Draft || $selfOrSame) {
                                $skipped++;

                                continue;
                            }

                            $evaluation->update($changes);
                            AuditLog::record('evaluation.evaluators_assigned', $evaluation, $changes);
                            $updated++;
                        }

                        Notification::make()
                            ->title("{$updated} penilaian dikemas kini".($skipped ? ", {$skipped} dilangkau" : ''))
                            ->body($skipped ? 'Dilangkau: bukan draf, atau PYD akan menilai diri sendiri, atau PP1 sama dengan PP2.' : null)
                            ->success()
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    /**
     * Publish one evaluation: shows PP1, PP2 and the combined final mark; asks for bonus
     * approvals only when the cycle enables bonus.
     */
    private static function publishAction(): Action
    {
        return Action::make('publish')
            ->label('Terbitkan')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (Evaluation $record): bool => $record->status === EvaluationStatus::Pp2Done)
            ->disabled(fn (Evaluation $record): bool => ! self::policiesConfirmed($record))
            ->tooltip(fn (Evaluation $record): ?string => self::policiesConfirmed($record) ? null : 'Sahkan wajaran PP1/PP2 dan dasar pemarkahan dalam tetapan kitaran dahulu.')
            ->requiresConfirmation()
            ->modalWidth('lg')
            ->modalHeading(fn (Evaluation $record): string => 'Terbitkan keputusan: '.$record->pyd->name)
            ->modalDescription(fn (Evaluation $record): HtmlString => self::summary($record))
            ->modalSubmitActionLabel('Terbitkan')
            ->schema(fn (Evaluation $record): array => self::publishSchema($record))
            ->action(function (Evaluation $record, array $data, Action $action): void {
                try {
                    $result = app(PublishEvaluation::class)->handle($record, auth()->user(), $data['bonus'] ?? [], (string) ($data['reason'] ?? ''));
                } catch (ValidationException $e) {
                    Notification::make()->title('Belum boleh diterbitkan')->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();
                    $action->halt();

                    return;
                }

                Notification::make()->title('Keputusan diterbitkan')->body('Markah akhir '.number_format((float) $result->total, 2).'. PYD kini boleh melihat markahnya.')->success()->send();
            });
    }

    /** Bonus fields (only when the cycle enables bonus) and the justification. */
    private static function publishSchema(Evaluation $record): array
    {
        if (! $record->cycle->setting('bonus_enabled')) {
            return [];
        }

        $grade = $record->grade->value;
        $proposals = ComponentReview::where('evaluation_id', $record->id)->whereIn('stage', [ReviewStage::Pp1, ReviewStage::Pp2])->get();
        $fields = [];

        foreach (Component::query()->applicableTo($record)->where('group_code', 'B')->get() as $component) {
            $proposed = fn (ReviewStage $stage) => (float) ($proposals->first(fn ($r) => (int) $r->component_id === (int) $component->id && $r->stage === $stage)?->overall_score ?? 0);

            $fields[] = TextInput::make("bonus.{$component->code}")
                ->label("{$component->code} · {$component->title}")
                ->numeric()
                ->minValue(0)
                ->maxValue($component->weightFor($grade))
                ->default($proposed(ReviewStage::Pp2))
                ->suffix('/ '.$component->weightFor($grade))
                ->helperText(sprintf('Cadangan PP1: %s · PP2: %s', $proposed(ReviewStage::Pp1), $proposed(ReviewStage::Pp2)));
        }

        $fields[] = Textarea::make('reason')
            ->label('Justifikasi kelulusan bonus')
            ->helperText('Wajib jika sebarang bonus diluluskan.')
            ->rows(2);

        return $fields;
    }

    /** PP1, PP2 and the final mark, shown before publishing. */
    private static function summary(Evaluation $record): HtmlString
    {
        $scorer = app(EvaluationScorer::class);
        $pp1 = $scorer->score($record, ReviewStage::Pp1);
        $pp2 = $scorer->score($record, ReviewStage::Pp2);
        $final = $scorer->final($record);
        $weight = (int) round($record->cycle->pp1Weight() * 100);

        return new HtmlString(sprintf(
            'PP1 (%s): <strong>%s</strong> · PP2 (%s): <strong>%s</strong><br>'
            .'Markah akhir = PP1 × %d%% + PP2 × %d%% = TERAS <strong>%s</strong> + JALUR <strong>%s</strong> = <strong>%s</strong><br>'
            .'Selepas diterbitkan, markah dibekukan dan PYD boleh melihatnya.',
            e($record->pp1?->name ?? '—'), number_format($pp1->base(), 2),
            e($record->pp2?->name ?? '—'), number_format($pp2->base(), 2),
            $weight, 100 - $weight,
            number_format($final->teras, 2), number_format($final->jalur, 2), number_format($final->base(), 2),
        ));
    }

    /** Reopen a stage, with a reason. Offered stages depend on the current status. */
    private static function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Buka semula')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (Evaluation $record): bool => ReopenEvaluation::optionsFor($record) !== [])
            ->modalHeading(fn (Evaluation $record): string => 'Buka semula: '.$record->pyd->name)
            ->modalDescription('Semua yang berlaku selepas peringkat yang dipilih dibatalkan, dan keputusan yang telah diterbitkan ditarik balik.')
            ->modalSubmitActionLabel('Buka semula')
            ->schema(fn (Evaluation $record): array => [
                Select::make('stage')
                    ->label('Peringkat')
                    ->options(ReopenEvaluation::optionsFor($record))
                    ->required(),
                Textarea::make('reason')
                    ->label('Sebab')
                    ->required()
                    ->rows(2),
            ])
            ->action(function (Evaluation $record, array $data): void {
                app(ReopenEvaluation::class)->handle($record, $data['stage'], $data['reason']);

                Notification::make()->title('Dibuka semula')->body('Status kini: '.$record->fresh()->status->label().'.')->success()->send();
            });
    }

    private static function policiesConfirmed(Evaluation $record): bool
    {
        return (bool) $record->cycle->setting('combine_confirmed') && (bool) $record->cycle->setting('rules_confirmed');
    }

    /** PP1 or PP2 proposed a bonus, so HR must decide it in the single publish action. */
    private static function hasBonusProposal(Evaluation $evaluation): bool
    {
        return $evaluation->cycle->setting('bonus_enabled')
            && ComponentReview::where('evaluation_id', $evaluation->id)
                ->whereIn('stage', [ReviewStage::Pp1, ReviewStage::Pp2])
                ->where('overall_score', '>', 0)
                ->whereHas('component', fn ($q) => $q->where('group_code', 'B'))
                ->exists();
    }

    /** @return array<int, string> */
    private static function staffOptions(): array
    {
        return User::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $staff): array => [$staff->id => EvaluationForm::staffLabel($staff)])
            ->all();
    }
}
