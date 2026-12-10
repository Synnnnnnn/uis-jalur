<x-layouts::auth title="Log masuk">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl" level="1">Selamat datang</flux:heading>
            <flux:subheading>Log masuk untuk mengakses ruang kerja e-LNPT anda.</flux:subheading>
        </div>

        <!-- Session Status -->
        <x-auth-session-status :status="session('status')" />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="email"
                label="E-mel"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="nama@uis.edu.my"
            />

            <div class="relative">
                <flux:input
                    name="password"
                    label="Kata laluan"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="Kata laluan"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute top-0 end-0 text-sm" :href="route('password.request')" wire:navigate>
                        Lupa kata laluan?
                    </flux:link>
                @endif
            </div>

            <flux:checkbox name="remember" label="Ingat saya" :checked="old('remember')" />

            <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                Log masuk
            </flux:button>
        </form>

        <flux:text size="sm" class="text-center">
            Akaun disediakan oleh HR. Hubungi HR jika anda belum mempunyai akaun atau akaun anda tidak aktif.
        </flux:text>

        @if (Route::has('register'))
            <div class="space-x-1 text-center text-sm text-zinc-600 dark:text-zinc-400">
                <span>Belum mempunyai akaun?</span>
                <flux:link :href="route('register')" wire:navigate>Daftar</flux:link>
            </div>
        @endif
    </div>
</x-layouts::auth>
