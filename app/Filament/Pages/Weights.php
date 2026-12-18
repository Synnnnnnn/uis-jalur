<?php

namespace App\Filament\Pages;

use App\Support\WeightSimulation;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use UnitEnum;

class Weights extends Page
{
    protected static ?string $title = 'Simulasi pemberat';

    protected static string|UnitEnum|null $navigationGroup = 'Simulate';

    protected string $view = 'filament.pages.weights';

    #[Locked]
    public array $report = [];

    #[Locked]
    public int $seed = 2026;

    public string $selected = 'T01';

    public static function canAccess(): bool
    {
        return Demo::canAccess();
    }

    public function simulate(WeightSimulation $simulation): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->report !== []) {
            $this->seed++;
        }
        $this->report = $simulation->run($this->seed);
    }
}
