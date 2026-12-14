<?php

namespace App\Filament\Pages;

use App\Support\DemoDataset;
use App\Support\DemoGenerator;
use App\Support\SimulatedTraffic;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
            ->requiresConfirmation()
            ->modalHeading(fn (): string => DemoDataset::active() ? 'Tukar ke data biasa?' : 'Tukar ke data demo?')
            ->modalDescription('Semua pengguna akan dilog keluar. Dalam mod demo, seluruh sistem menggunakan pangkalan data rekaan; log masuk semula dengan akaun demo di halaman log masuk.')
            ->action(function (): void {
                abort_unless(static::canAccess(), 403);
                $this->redirect(static::switchDemoMode());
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
            ->modalDescription('Membina semula pangkalan data demo: kakitangan rekaan, akaun bagi setiap peranan dan kitaran "Demo LNPT 2026". Pangkalan data sebenar tidak diubah. Kata laluan: password.')
            ->modalSubmitActionLabel('Jana')
            ->schema([
                ToggleButtons::make('lecturers')
                    ->label('Pensyarah tambahan')
                    ->options(collect(DemoGenerator::SIZES)->mapWithKeys(fn (int $n): array => [(string) $n => (string) $n])->all())
                    ->inline()
                    ->default((string) DemoGenerator::SIZES[0])
                    ->required(),
            ])
            ->action(function (array $data, DemoDataset $dataset): void {
                abort_unless(static::canAccess(), 403);
                $result = $dataset->regenerate((int) $data['lecturers']);
                $status = "Data demo sedia: {$result['lecturers']} kakitangan, {$result['evaluations']} LNPT. Log masuk semula dengan akaun demo.";

                // Every account was rebuilt, so the current sign-in no longer matches: sign in again.
                if (DemoDataset::active()) {
                    $this->redirect(static::signOutEveryone($status));

                    return;
                }

                Notification::make()->success()->title('Data demo sedia')->body($status)->send();
            });
    }

    /**
     * Turns demo mode on or off. The data underneath every signed-in user changes, so everyone is
     * signed out (sessions are kept in the real database). Returns where to go next: the login page.
     */
    public static function switchDemoMode(): string
    {
        app(SimulatedTraffic::class)->toggleData(app(DemoDataset::class));

        return static::signOutEveryone();
    }

    /** Signs everyone out (sessions live in the real database) and returns the login page URL. */
    public static function signOutEveryone(?string $status = null): string
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->delete();
        }

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();

        if ($status !== null) {
            session()->flash('status', $status);
        }

        return route('login');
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
