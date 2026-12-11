<?php

use App\Models\Evaluation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| "LNPT saya": straight to the user's own LNPT in the newest cycle. HR opens LNPTs per cycle
| (and tags PP1 / PP2), so until then this page says so, instead of bouncing back home.
| Outside the PYD period the LNPT itself still opens, read-only, with the period's dates.
*/
new #[Title('LNPT saya')] class extends Component {
    public function mount(): void
    {
        $user = Auth::user();

        // HR and admins have no LNPT of their own; they work in the admin panel.
        if ($user->managesLnpt()) {
            $this->redirect($user->homeUrl());

            return;
        }

        $evaluation = Evaluation::query()
            ->where('user_id', $user->id)
            ->join('cycles', 'cycles.id', '=', 'evaluations.cycle_id')
            ->orderByDesc('cycles.period_start')
            ->select('evaluations.*')
            ->first();

        if ($evaluation !== null) {
            $this->redirectRoute('lnpt.fill', ['evaluation' => $evaluation]);
        }
    }
}; ?>

<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:breadcrumbs>
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>e-LNPT</flux:breadcrumbs.item>
        <flux:breadcrumbs.item>LNPT saya</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <flux:callout icon="information-circle" color="amber">
        <flux:callout.heading>LNPT anda belum dibuka</flux:callout.heading>
        <flux:callout.text>
            HR membuka LNPT bagi setiap kitaran penilaian dan menetapkan PP1 serta PP2 anda.
            Sila hubungi HR jika anda perlu mengisinya sekarang.
        </flux:callout.text>
    </flux:callout>

    <div>
        <flux:button icon="arrow-left" :href="route('dashboard')" wire:navigate>Kembali ke Utama</flux:button>
    </div>
</div>
