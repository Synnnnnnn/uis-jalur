@php
    $demo = request()->routeIs('filament.admin.pages.demo');
@endphp

<nav class="uis-admin-modes" aria-label="Mod pentadbiran">
    <x-filament::button
        tag="a"
        :href="\App\Filament\Pages\Dashboard::getUrl()"
        :color="$demo ? 'gray' : 'primary'"
        :aria-current="$demo ? null : 'page'"
    >
        Live
    </x-filament::button>
    <x-filament::button
        tag="a"
        :href="\App\Filament\Pages\Demo::getUrl()"
        :color="$demo ? 'primary' : 'gray'"
        :aria-current="$demo ? 'page' : null"
    >
        Demo
    </x-filament::button>
</nav>
