{{-- All sign-in pages (log in, forgot / reset password, two-factor, confirm password) use the split layout. --}}
<x-layouts::auth.split :title="$title ?? null">
    {{ $slot }}
</x-layouts::auth.split>
