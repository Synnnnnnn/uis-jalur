<?php

namespace App\Filament\Resources\Concerns;

use App\Support\DemoDataset;
use Illuminate\Database\Eloquent\Builder;

/** Setup lists read the mock database in demo mode, also where no web request switched it. */
trait PreviewsDemoDataset
{
    public static function getEloquentQuery(): Builder
    {
        if (! DemoDataset::active()) {
            return parent::getEloquentQuery();
        }

        return DemoDataset::query(static::getModel());
    }
}
