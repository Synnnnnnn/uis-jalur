<!DOCTYPE html>
<html lang="ms">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <main class="mx-auto max-w-3xl px-6 py-10 sm:py-16">
            <a href="{{ route('login') }}" class="text-sm font-medium text-emerald-700 hover:underline dark:text-emerald-400">
                Kembali ke log masuk
            </a>
            <article class="mt-6 space-y-6 [&_h2]:text-lg [&_h2]:font-semibold [&_p]:mt-2 [&_p]:leading-relaxed">
                <h1 class="text-3xl font-semibold tracking-tight">{{ $title }}</h1>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Draf untuk semakan UIS sebelum penerbitan rasmi.</p>
                {{ $slot }}
            </article>
        </main>
    </body>
</html>
