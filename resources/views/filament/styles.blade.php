{{--
| Small style touches for the Filament panel, added to <head> by AdminPanelProvider (render hook),
| so no custom Filament theme build is needed.
--}}
<style>
    html.fi.dark {
        --gray-700: #2c4538;
        --gray-800: #1b3025;
        --gray-900: #12221b;
        --gray-950: #0b1713;
    }

    /* A clear edge between the sidebar and the page, like the staff (Flux) sidebar. Desktop only:
       on phones the sidebar slides over the page and Filament already shades it. */
    @media (min-width: 64rem) {
        .fi-main-sidebar {
            border-inline-end: 1px solid rgb(0 0 0 / 0.08);
            box-shadow: 4px 0 16px -6px rgb(0 0 0 / 0.12);
        }

        .dark .fi-main-sidebar {
            border-inline-end-color: rgb(255 255 255 / 0.08);
            box-shadow: 4px 0 20px -6px rgb(0 0 0 / 0.6);
        }
    }
    .fi-sidebar-item[aria-disabled="true"] {
        cursor: not-allowed;
    }

    .fi-sidebar-item[aria-disabled="true"] .fi-sidebar-item-btn {
        opacity: 0.55;
        pointer-events: none;
    }
</style>
