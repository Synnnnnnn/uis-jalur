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
    .uis-demo-stages {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
        gap: 1rem;
    }

    .uis-demo-stage {
        display: grid;
        gap: .35rem;
        padding: 1rem;
        border: 1px solid var(--gray-300);
        border-radius: .75rem;
    }

    .dark .uis-demo-stage {
        border-color: var(--gray-700);
    }

    .uis-demo-stage strong {
        font-size: 1.75rem;
        color: var(--primary-600);
        font-variant-numeric: tabular-nums;
    }

    .dark .uis-demo-stage strong {
        color: var(--primary-400);
    }

    .uis-demo-control {
        margin-top: 1rem;
    }
    .uis-sim-log {
        margin-top: 1.5rem;
        overflow-x: auto;
    }

    .uis-sim-log table {
        width: 100%;
        text-align: start;
        border-collapse: collapse;
    }

    .uis-sim-log caption {
        margin-bottom: .5rem;
        font-weight: 600;
        text-align: start;
    }

    .uis-sim-log :is(th, td) {
        padding: .55rem .5rem;
        border-bottom: 1px solid var(--gray-300);
        text-align: start;
    }

    .dark .uis-sim-log :is(th, td) {
        border-bottom-color: var(--gray-700);
    }

    /* "?" help icons sit right beside their label or section heading, not at the far edge. */
    .fi-fo-field .fi-fo-field-label-ctn:has(> .fi-fo-field-label + .fi-sc) {
        column-gap: .375rem;
        justify-content: flex-start;
    }

    .fi-fo-field .fi-fo-field-label-ctn > .fi-fo-field-label + .fi-sc {
        flex-grow: 0;
        width: auto;
    }

    .fi-section .fi-section-header-content:has(> .fi-section-header-after-ctn) .fi-section-header-text-ctn {
        flex: 0 1 auto;
    }

    .fi-section .fi-section-header-content:has(> .fi-section-header-after-ctn) {
        justify-content: flex-start;
        column-gap: .375rem;
    }

    .uis-demo-mode { margin-top: -1rem; padding-inline: .5rem; }

    .uis-demo-mode-btn {
        display: flex;
        align-items: center;
        gap: .625rem;
        width: 100%;
        padding: .5rem .75rem;
        border-radius: .5rem;
        font-size: .875rem;
        font-weight: 500;
        color: var(--gray-700);
    }

    .dark .uis-demo-mode-btn { color: var(--gray-200); }
    .uis-demo-mode-btn:hover { background: var(--gray-100); }
    .dark .uis-demo-mode-btn:hover { background: rgb(255 255 255 / .05); }

    .uis-demo-mode-dot {
        width: .5rem;
        height: .5rem;
        border-radius: 999px;
        background: var(--gray-400);
    }

    .uis-demo-mode-dot.is-on { background: var(--primary-500); box-shadow: 0 0 0 3px rgb(16 185 129 / .2); }
</style>
