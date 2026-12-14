<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\SetupNavigation;
use App\Filament\Resources\Cycles\CycleResource;
use App\Models\Cycle;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    public function mount(): void
    {
        if (! Cycle::query()->exists()) {
            $this->redirect(CycleResource::getUrl('create'));
        }
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        return Cycle::query()->exists()
            ? $items
            : SetupNavigation::disable($items, 'Tambah kitaran penilaian terlebih dahulu.');
    }
}
