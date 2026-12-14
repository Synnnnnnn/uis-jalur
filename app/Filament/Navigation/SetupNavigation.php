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
            // Filament drops navigation items without a URL, even when they are visible.
            $item->url('#')
                ->activeWhen(fn (): bool => false)
                ->extraAttributes([
                    'aria-disabled' => 'true',
                    'title' => $reason,
                    'x-on:click.capture.prevent.stop' => 'null',
                ], merge: true);
        }

        return $items;
    }
}
