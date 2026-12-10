{{--
| Filament brand, matching the Flux sidebar's: the e-LNPT mark in an emerald tile, then the name.
| Inline styles: Filament's own stylesheet only ships the utility classes Filament itself uses.
--}}
<div style="display:flex;align-items:center;gap:.625rem;">
    <span style="display:flex;align-items:center;justify-content:center;width:2rem;height:2rem;border-radius:.375rem;background:#059669;color:#fff;flex-shrink:0;">
        <x-app-logo-icon style="width:1.25rem;height:1.25rem;fill:currentColor;" />
    </span>
    <span style="font-size:.95rem;font-weight:600;color:inherit;white-space:nowrap;">{{ config('app.name') }}</span>
</div>
