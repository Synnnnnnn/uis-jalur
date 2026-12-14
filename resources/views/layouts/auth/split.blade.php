{{--
| Sign-in layout after the prototype (LNPT_UIS): a brand panel on the left, the form on the right.
| Theme colours: solid emerald panel (no gradient), olive/emerald Flux theme for the form.
| On small screens the panel collapses into a short header above the form.
--}}
<!DOCTYPE html>
<html lang="ms">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-900">
        <div class="grid min-h-dvh lg:grid-cols-[minmax(0,5fr)_minmax(0,4fr)]">
            {{-- Brand panel --}}
            <section class="relative hidden flex-col justify-between overflow-hidden bg-emerald-800 p-12 text-white lg:flex">
                {{-- Large faint mark in the corner, for texture without a gradient --}}
                <x-app-logo-icon class="pointer-events-none absolute -bottom-24 -right-24 size-[28rem] fill-current text-white/5" />

                <div class="relative flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-lg bg-white text-emerald-800">
                        <x-app-logo-icon class="size-7 fill-current" />
                    </span>
                    <div class="leading-tight">
                        <div class="font-semibold">Universiti Islam Selangor</div>
                        <div class="text-sm text-emerald-100">Pengurusan prestasi akademik</div>
                    </div>
                </div>

                <div class="relative max-w-lg">
                    <h1 class="text-5xl font-semibold leading-[1.1] tracking-tight">
                        Prestasi.<br>Keberhasilan.<br>Kecemerlangan.
                    </h1>
                    <p class="mt-6 text-lg text-emerald-50/90">
                        e-LNPT Akademik · Instrumen TERAS 60% dan JALUR 40%.
                    </p>
                </div>

                <div class="relative flex flex-wrap gap-x-6 gap-y-1 text-sm text-emerald-100/80">
                    <span>{{ config('app.name') }}</span>
                    <span>PYD · PP1 · PP2</span>
                    <span>&copy; {{ now()->year }} Universiti Islam Selangor</span>
                </div>
            </section>

            {{-- Form --}}
            <main class="flex flex-col">
                {{-- Small-screen header in place of the panel --}}
                <div class="flex items-center gap-3 bg-emerald-800 px-6 py-5 text-white lg:hidden">
                    <span class="flex size-9 items-center justify-center rounded-md bg-white text-emerald-800">
                        <x-app-logo-icon class="size-6 fill-current" />
                    </span>
                    <div class="leading-tight">
                        <div class="font-semibold">e-LNPT Akademik</div>
                        <div class="text-xs text-emerald-100">Universiti Islam Selangor</div>
                    </div>
                </div>

                <div class="flex flex-1 items-center justify-center px-6 py-12 sm:px-12">
                    <div class="flex w-full max-w-sm flex-col gap-6">
                        {{ $slot }}

                        <nav aria-label="Maklumat undang-undang" class="flex flex-wrap justify-center gap-x-4 gap-y-2 text-xs text-zinc-600 dark:text-zinc-400">
                            <a href="{{ route('terms') }}" class="hover:underline">Terma dan Syarat</a>
                            <a href="{{ route('privacy') }}" class="hover:underline">Dasar Privasi</a>
                        </nav>
                    </div>
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @include('partials.simulation-cursors')
        @fluxScripts
    </body>
</html>
