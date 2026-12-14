<?php

namespace App\Filament\Resources\Concerns;

use App\Support\DemoDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait PreviewsDemoDataset
{
    public static function getEloquentQuery(): Builder
    {
        if (! DemoDataset::active()) {
            return parent::getEloquentQuery();
        }

        return DemoDataset::query(static::getModel());
    }

    public static function canCreate(): bool
    {
        return ! DemoDataset::active() && parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        return ! DemoDataset::active() && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return ! DemoDataset::active() && parent::canDelete($record);
    }
}
