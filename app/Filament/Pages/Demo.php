<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Demo extends Page
{
    protected static ?string $title = 'Simulasi UIS Jalur';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.demo';

    public static function canAccess(): bool
    {
        return app()->isLocal();
    }
}
