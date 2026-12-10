<?php

use App\Models\Cycle;
use App\Reports\GapReport;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| Faculty-level view of the 2019 -> TERAS + JALUR conversion: for the stakeholder.
| What the old form already gives the new rubric, what needs an evaluator, what is new.
*/
new #[Title('Analisis jurang 2019')] class extends Component {
    #[Url(as: 'kitaran')]
    public ?int $cycleId = null;

    public function mount(): void
    {
        $this->cycleId ??= Cycle::latest('period_start')->value('id');
    }

    #[Computed]
    public function cycles(): Collection
    {
        return Cycle::latest('period_start')->get(['id', 'title']);
    }

    #[Computed]
    public function report(): ?array
    {
        $cycle = $this->cycleId ? Cycle::find($this->cycleId) : null;

        return $cycle ? app(GapReport::class)->forCycle($cycle) : null;
    }

    /** Average of each total across lecturers. */
    #[Computed]
    public function averages(): array
    {
        $lecturers = collect($this->report['lecturers'] ?? []);
        $count = max($lecturers->count(), 1);
        $sum = fn (string $key) => $lecturers->sum(fn ($l) => $l['totals'][$key]) / $count;
        $old = $lecturers->pluck('evaluation.legacy_mark')->filter(fn ($v) => $v !== null);

        return [
            'auto_mark' => $sum('auto_mark'),
            'auto_max' => $sum('auto_max'),
            'evaluator_max' => $sum('evaluator_max'),
            'gap_max' => $sum('gap_max'),
            'old_mark' => $old->isNotEmpty() ? $old->avg() : null,
        ];
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:heading size="xl" level="1">Analisis jurang: LNPT 2019 → TERAS + JALUR</flux:heading>
            <flux:text class="mt-1 max-w-3xl">
                Data borang LNPT 2019 dimasukkan ke komponen baharu dan dikira dengan rubrik 2026.
                Semua rekod 2019 dianggap sah (telah disahkan PPP/PPK dahulu). Bonus tidak termasuk.
            </flux:text>
        </div>

        <flux:select wire:model.live="cycleId" class="sm:max-w-60" label="Kitaran">
            @foreach ($this->cycles as $cycle)
                <flux:select.option value="{{ $cycle->id }}">{{ $cycle->title }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if (! $this->report || $this->report['lecturers'] === [])
        <flux:callout icon="information-circle">
            <flux:callout.heading>Belum ada data 2019 dalam kitaran ini</flux:callout.heading>
            <flux:callout.text>
                Isi templat <code>database/templates/lnpt_2019_template.csv</code>, kemudian jalankan
                <code>php artisan lnpt:import-2019 &lt;fail.csv&gt; --cycle="{{ $this->cycles->firstWhere('id', $cycleId)?->title }}"</code>.
                Panduan: <code>docs/lnpt-2019-import.md</code>.
            </flux:callout.text>
        </flux:callout>
    @else
        @php($avg = $this->averages)

        {{-- Average split of 100 marks --}}
        <flux:card class="flex flex-col gap-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <flux:heading size="lg" level="2">Purata bagi {{ count($this->report['lecturers']) }} pensyarah (daripada 100 markah)</flux:heading>
                @if ($avg['old_mark'] !== null)
                    <flux:text>Purata markah rasmi 2019: <span class="font-semibold text-zinc-800 dark:text-white">{{ number_format($avg['old_mark'], 2) }}</span></flux:text>
                @endif
            </div>

            <div class="flex h-6 w-full overflow-hidden rounded-md" role="img" aria-label="Pecahan markah">
                <div class="bg-emerald-600" style="width: {{ $avg['auto_mark'] }}%"></div>
                <div class="bg-emerald-300 dark:bg-emerald-900" style="width: {{ $avg['auto_max'] - $avg['auto_mark'] }}%"></div>
                <div class="bg-amber-400" style="width: {{ $avg['evaluator_max'] }}%"></div>
                <div class="bg-red-400" style="width: {{ $avg['gap_max'] }}%"></div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <div class="flex items-center gap-2"><span class="size-3 rounded-sm bg-emerald-600"></span><flux:text class="font-medium text-zinc-800 dark:text-white">Dikira automatik</flux:text></div>
                    <flux:heading size="xl" class="mt-1">{{ number_format($avg['auto_mark'], 1) }} <span class="text-base font-normal text-zinc-500">/ {{ number_format($avg['auto_max'], 1) }}</span></flux:heading>
                    <flux:text size="sm">Formula baharu boleh mengira terus daripada data 2019 (jam mengajar, penyeliaan, penyelidikan, penerbitan).</flux:text>
                </div>
                <div>
                    <div class="flex items-center gap-2"><span class="size-3 rounded-sm bg-amber-400"></span><flux:text class="font-medium text-zinc-800 dark:text-white">Perlu skor penilai</flux:text></div>
                    <flux:heading size="xl" class="mt-1">{{ number_format($avg['evaluator_max'], 1) }}</flux:heading>
                    <flux:text size="sm">Bukti 2019 ada, tetapi rubrik baharu memerlukan penilaian 1–5 oleh PP1/PP2.</flux:text>
                </div>
                <div>
                    <div class="flex items-center gap-2"><span class="size-3 rounded-sm bg-red-400"></span><flux:text class="font-medium text-zinc-800 dark:text-white">Tiada data 2019</flux:text></div>
                    <flux:heading size="xl" class="mt-1">{{ number_format($avg['gap_max'], 1) }}</flux:heading>
                    <flux:text size="sm">Perkara yang tidak pernah dikumpul oleh borang 2019. Inilah yang ditambah oleh rubrik baharu.</flux:text>
                </div>
            </div>
        </flux:card>

        {{-- Component by component --}}
        <flux:card class="flex flex-col gap-3">
            <div>
                <flux:heading size="lg" level="2">Mengikut komponen</flux:heading>
                <flux:text class="mt-1">Bilangan pensyarah dalam setiap keadaan. Komponen JALUR hanya dikira bagi pensyarah dalam jalur itu.</flux:text>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Komponen</flux:table.column>
                    <flux:table.column align="end">Automatik</flux:table.column>
                    <flux:table.column align="end">Perlu penilai</flux:table.column>
                    <flux:table.column align="end">Tiada data</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->report['components'] as $code => $row)
                        <flux:table.row wire:key="component-{{ $code }}">
                            <flux:table.cell><span class="font-medium text-zinc-800 dark:text-white">{{ $code }}</span> · {{ $row['title'] }}</flux:table.cell>
                            <flux:table.cell align="end">@if ($row['auto']) <flux:badge size="sm" color="emerald">{{ $row['auto'] }}</flux:badge> @endif</flux:table.cell>
                            <flux:table.cell align="end">@if ($row['evaluator']) <flux:badge size="sm" color="amber">{{ $row['evaluator'] }}</flux:badge> @endif</flux:table.cell>
                            <flux:table.cell align="end">@if ($row['gap']) <flux:badge size="sm" color="red">{{ $row['gap'] }}</flux:badge> @endif</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        {{-- Lecturers --}}
        <flux:card class="flex flex-col gap-3">
            <flux:heading size="lg" level="2">Mengikut pensyarah</flux:heading>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Pensyarah</flux:table.column>
                    <flux:table.column>Mod → Jalur</flux:table.column>
                    <flux:table.column align="end">Markah 2019</flux:table.column>
                    <flux:table.column align="end">Automatik</flux:table.column>
                    <flux:table.column align="end">Perlu penilai</flux:table.column>
                    <flux:table.column align="end">Tiada data</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->report['lecturers'] as $lecturer)
                        @php($evaluation = $lecturer['evaluation'])
                        @php($totals = $lecturer['totals'])
                        <flux:table.row wire:key="lecturer-{{ $evaluation->id }}">
                            <flux:table.cell>
                                <div class="font-medium text-zinc-800 dark:text-white">{{ $evaluation->pyd->name }}</div>
                                <div class="text-xs text-zinc-500">{{ $evaluation->pyd->staff_no }} · {{ $evaluation->grade?->value }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $evaluation->legacy_mod ? 'Mod '.$evaluation->legacy_mod.' → ' : '' }}{{ $evaluation->jalur?->value }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $evaluation->legacy_mark !== null ? number_format((float) $evaluation->legacy_mark, 2) : '—' }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($totals['auto_mark'], 2) }} / {{ number_format($totals['auto_max'], 1) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($totals['evaluator_max'], 1) }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($totals['gap_max'], 1) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('reports.gap.detail', $evaluation)" wire:navigate>Butiran</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif
</div>
