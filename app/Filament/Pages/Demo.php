<?php

namespace App\Filament\Pages;

use App\Support\DemoDataset;
use App\Support\DemoGenerator;
use App\Support\SimulatedTraffic;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class Demo extends Page
{
    protected static ?string $title = 'Aktiviti simulasi';

    protected static string|UnitEnum|null $navigationGroup = 'Simulate';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCursorArrowRays;

    protected string $view = 'filament.pages.demo';

    public int $logOffset = 0;

    public static function canAccess(): bool
    {
        return app()->isLocal() && (auth()->user()?->isAdmin() ?? false);
    }

    public function toggleDemoDataAction(): Action
    {
        return Action::make('toggleDemoData')
            ->label(fn (): string => DemoDataset::active() ? 'Tukar ke data biasa' : 'Tukar ke data demo')
            ->action(function (SimulatedTraffic $traffic, DemoDataset $dataset): void {
                abort_unless(static::canAccess(), 403);
                $traffic->toggleData($dataset);
                $this->dispatch('refresh-sidebar');
                $this->logOffset = 0;
            });
    }

    /** Fills the local database with many fictional lecturers, role accounts and their LNPTs. */
    public function generateDemoDataAction(): Action
    {
        return Action::make('generateDemoData')
            ->label('Jana data demo')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->modalHeading('Jana data demo')
            ->modalDescription('Menambah kakitangan contoh (@sampel.uis.test), akaun bagi setiap peranan dan kitaran "Demo LNPT 2026" dalam pangkalan data tempatan. Kakitangan sebenar tidak diubah. Kata laluan: password.')
            ->modalSubmitActionLabel('Jana')
            ->schema([
                Select::make('size')
                    ->label('Pensyarah tambahan')
                    ->options(array_combine(DemoGenerator::SIZES, DemoGenerator::SIZES))
                    ->default(DemoGenerator::SIZES[0])
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (array $data, DemoGenerator $generator): void {
                abort_unless(static::canAccess(), 403);
                $result = $generator->generate((int) $data['size']);
                $this->dispatch('refresh-sidebar');

                Notification::make()
                    ->success()
                    ->title('Data demo sedia')
                    ->body("{$result['lecturers']} kakitangan contoh · {$result['evaluations']} LNPT dalam kitaran demo.")
                    ->send();
            });
    }

    public function toggleCursorsAction(): Action
    {
        return Action::make('toggleCursors')
            ->label(fn (): string => app(SimulatedTraffic::class)->state()['cursors'] ? 'Sembunyikan kursor' : 'Paparkan kursor')
            ->color('gray')
            ->action(function (SimulatedTraffic $traffic): void {
                abort_unless(static::canAccess(), 403);
                $traffic->toggleCursors();
            });
    }

    public function viewOlder(): void
    {
        abort_unless(static::canAccess(), 403);

        if (app(SimulatedTraffic::class)->log($this->logOffset)['older']) {
            $this->logOffset++;
        }
    }

    public function viewLatest(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->logOffset = 0;
    }
}
