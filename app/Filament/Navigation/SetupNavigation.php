<?php

namespace App\Filament\Navigation;

use Filament\Navigation\NavigationItem;

class SetupNavigation
{
    /**
     * @param  array<NavigationItem>  $items
     * @return array<NavigationItem>
     */
    public static function disable(array $items, string $reason): array
    {
        foreach ($items as $item) {
            $item->url(null)
                ->activeWhen(null)
                ->extraAttributes(['aria-disabled' => 'true', 'title' => $reason], merge: true);
        }

        return $items;
    }
}
