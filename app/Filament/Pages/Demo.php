<?php

namespace App\Filament\Pages;

use App\Support\DemoDataset;
use App\Support\SimulatedTraffic;
use BackedEnum;
use Filament\Actions\Action;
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('toggleDemoData')
                ->label(fn (): string => DemoDataset::active() ? 'Henti data demo' : 'Aktifkan data demo')
                ->action(function (SimulatedTraffic $traffic, DemoDataset $dataset): void {
                    abort_unless(static::canAccess(), 403);
                    $traffic->toggleData($dataset);
                    $this->dispatch('refresh-sidebar');
                    $this->logOffset = 0;
                }),
            Action::make('toggleCursors')
                ->label(fn (): string => app(SimulatedTraffic::class)->state()['cursors'] ? 'Sembunyikan kursor' : 'Paparkan kursor')
                ->color('gray')
                ->action(function (SimulatedTraffic $traffic, DemoDataset $dataset): void {
                    abort_unless(static::canAccess(), 403);
                    $traffic->toggleCursors();
                }),
        ];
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
