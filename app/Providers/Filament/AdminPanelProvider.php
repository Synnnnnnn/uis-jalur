<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Demo;
use App\Filament\Resources\Evaluations\Widgets\EvaluationStats;
use App\Http\Middleware\UseDemoDatabase;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // No ->login(): the panel has no login page of its own. Guests are sent to the
            // starter kit's /login (one login for everyone) and come back here afterwards.
            ->brandName('UIS Jalur')
            // Same structure as the staff (Flux) side: logo and name at the top of the sidebar,
            // search under it, the user menu at the bottom of the sidebar, and no top bar.
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('favicon.svg'))
            ->topbar(false)
            // A border and soft shadow on the sidebar's edge (see resources/views/filament/styles.blade.php).
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.styles'))
            // Local admins: a demo mode switch right under the Simulate group (the last one).
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn () => Demo::canAccess() ? view('filament.demo-mode-toggle') : '')
            // HR and admins land here after login; this takes them to the lecturer-side pages.
            ->userMenuItems([
                Action::make('lnpt')
                    ->label('Laman e-LNPT')
                    ->icon(Heroicon::OutlinedHome)
                    ->url(fn (): string => route('dashboard')),
            ])
            ->colors([
                'primary' => Color::Emerald,
                'gray' => Color::Olive,
            ])
            ->navigationGroups([
                'Penilaian',
                'Akademik',
                'Organisasi',
                'Simulate',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')

            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Home: the open cycle's stats (the sign-out card is gone; that is in the sidebar now).
            ->widgets([
                EvaluationStats::class,
            ])
            ->middleware([
                UseDemoDatabase::class, // demo mode: the panel runs on the mock database
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
