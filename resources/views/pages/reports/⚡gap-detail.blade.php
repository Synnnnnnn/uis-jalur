<?php

use App\Models\Evaluation;
use App\Reports\GapReport;
use Database\Seeders\Lnpt2019MappingSeeder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One lecturer: every TERAS + JALUR component, which bucket it lands in, and which 2019 items fed it.
*/
new #[Title('Butiran jurang 2019')] class extends Component {
    public Evaluation $evaluation;

    public function mount(Evaluation $evaluation): void
    {
        $this->evaluation = $evaluation->load('pyd', 'cycle', 'records.reviews', 'componentReviews');
    }

    #[Computed]
    public function report(): array
    {
        return app(GapReport::class)->forEvaluation($this->evaluation);
    }

    public function bucketLabel(string $bucket): string
    {
        return match ($bucket) {
            GapReport::AUTO => 'Automatik',
            GapReport::EVALUATOR => 'Perlu penilai',
            default => 'Tiada data',
        };
    }

    public function bucketColor(string $bucket): string
    {
        return match ($bucket) {
            GapReport::AUTO => 'emerald',
            GapReport::EVALUATOR => 'amber',
            default => 'red',
        };
    }

    public function itemLabel(string $item): string
    {
        return Lnpt2019MappingSeeder::ITEMS[$item] ?? $item;
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    @php($totals = $this->report['totals'])

    <div>
        <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('reports.gap', ['kitaran' => $evaluation->cycle_id])" wire:navigate class="-ms-2 mb-2">Analisis jurang</flux:button>
        <flux:heading size="xl" level="1">{{ $evaluation->pyd->name }}</flux:heading>
        <flux:text class="mt-1">
            {{ $evaluation->pyd->staff_no }} · Gred {{ $evaluation->grade?->value }}
            · {{ $evaluation->legacy_mod ? 'Mod '.$evaluation->legacy_mod.' → ' : '' }}{{ $evaluation->jalur?->value }} {{ $evaluation->jalur?->label() }}
            · sasaran {{ (float) $evaluation->teaching_target }} jam
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-4">
        <flux:card>
            <flux:text size="sm">Markah rasmi 2019</flux:text>
            <flux:heading size="xl" class="mt-1">{{ $evaluation->legacy_mark !== null ? number_format((float) $evaluation->legacy_mark, 2) : '—' }}</flux:heading>
        </flux:card>
        <flux:card>
            <flux:text size="sm">Dikira automatik</flux:text>
            <flux:heading size="xl" class="mt-1 text-emerald-600 dark:text-emerald-400">{{ number_format($totals['auto_mark'], 2) }} <span class="text-base font-normal text-zinc-500">/ {{ number_format($totals['auto_max'], 1) }}</span></flux:heading>
        </flux:card>
        <flux:card>
            <flux:text size="sm">Perlu skor penilai</flux:text>
            <flux:heading size="xl" class="mt-1 text-amber-600 dark:text-amber-400">{{ number_format($totals['evaluator_max'], 1) }}</flux:heading>
        </flux:card>
        <flux:card>
            <flux:text size="sm">Tiada data 2019</flux:text>
            <flux:heading size="xl" class="mt-1 text-red-600 dark:text-red-400">{{ number_format($totals['gap_max'], 1) }}</flux:heading>
        </flux:card>
    </div>

    <flux:card>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Komponen</flux:table.column>
                <flux:table.column align="end">Maks</flux:table.column>
                <flux:table.column>Keadaan</flux:table.column>
                <flux:table.column align="end">Markah</flux:table.column>
                <flux:table.column>Daripada data 2019</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->report['components'] as $row)
                    <flux:table.row wire:key="row-{{ $row['code'] }}">
                        <flux:table.cell class="max-w-xs whitespace-normal">
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $row['code'] }} · {{ $row['title'] }}</div>
                            <div class="text-xs text-zinc-500">{{ $row['note'] }}</div>
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ $row['max'] + 0 }}</flux:table.cell>
                        <flux:table.cell><flux:badge size="sm" :color="$this->bucketColor($row['bucket'])">{{ $this->bucketLabel($row['bucket']) }}</flux:badge></flux:table.cell>
                        <flux:table.cell align="end">{{ $row['mark'] !== null ? number_format($row['mark'], 2) : '—' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-normal text-sm">{{ implode(', ', $row['sources']) ?: '—' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @if ($evaluation->legacy_unmapped)
        <flux:callout icon="archive-box">
            <flux:callout.heading>Hanya dalam LNPT 2019</flux:callout.heading>
            <flux:callout.text>
                Item ini dinilai dalam rubrik 2019 tetapi tiada tempat dalam TERAS + JALUR:
                @foreach ($evaluation->legacy_unmapped as $item => $count)
                    {{ $this->itemLabel($item) }} ×{{ $count }}@if (! $loop->last), @endif
                @endforeach
            </flux:callout.text>
        </flux:callout>
    @endif
</div>
