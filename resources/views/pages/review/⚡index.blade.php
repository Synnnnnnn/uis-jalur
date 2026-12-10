<?php

use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Scoring\EvaluationScorer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| PP1 / PP2: every lecturer this user evaluates in a cycle (layout after a subscriptions data
| table: tabs with counts, search, filters, sortable columns). A PYD's draft stays private until
| they submit, so drafts are counted but not listed.
*/
new #[Title('Penilaian PYD')] class extends Component {
    #[Url(as: 'kitaran')]
    public ?int $cycleId = null;

    /** Tab: '', 'action', 'waiting', 'done'. */
    #[Url(as: 'keadaan', except: '')]
    public string $state = '';

    #[Url(as: 'cari', except: '')]
    public string $search = '';

    #[Url(as: 'peranan', except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $jalur = '';

    #[Url(as: 'gred', except: '')]
    public string $grade = '';

    /** 'turn' (their turn first), 'name', 'submitted', 'mark'. */
    #[Url(as: 'susun', except: 'turn')]
    public string $sortBy = 'turn';

    #[Url(as: 'arah', except: 'asc')]
    public string $sortDirection = 'asc';

    public function mount(): void
    {
        $this->cycleId ??= $this->cycles->first()?->id;
    }

    /** Cycles in which this user evaluates someone, newest first. */
    #[Computed]
    public function cycles(): Collection
    {
        return Cycle::query()
            ->whereHas('evaluations', fn ($q) => $q->assignedTo(Auth::user()))
            ->latest('period_start')
            ->get();
    }

    #[Computed]
    public function cycle(): ?Cycle
    {
        return $this->cycles->firstWhere('id', $this->cycleId);
    }

    /** Everything assigned to this user in the cycle, each with stage, state and (when done) their mark. */
    #[Computed]
    public function assigned(): Collection
    {
        if (! $this->cycle) {
            return collect();
        }

        $user = Auth::user();
        $scorer = app(EvaluationScorer::class);

        return Evaluation::query()
            ->whereBelongsTo($this->cycle)
            ->assignedTo($user)
            ->with(['pyd.department', 'cycle'])
            ->get()
            ->map(function (Evaluation $evaluation) use ($user, $scorer) {
                $stage = $evaluation->stageFor($user);
                $state = $evaluation->reviewStateFor($user);

                return (object) [
                    'evaluation' => $evaluation,
                    'stage' => $stage,
                    'state' => $state,
                    'mark' => $state === 'done' ? $scorer->score($evaluation, $stage)->base() : null,
                ];
            });
    }

    /** Submitted ones only (drafts are private), before the tab and filters. */
    #[Computed]
    public function submitted(): Collection
    {
        return $this->assigned->reject(fn ($row) => $row->state === 'draft')->values();
    }

    /** What the filters (not the tab) leave, so tab counts follow the filters. */
    #[Computed]
    public function filtered(): Collection
    {
        $search = mb_strtolower(trim($this->search));

        return $this->submitted
            ->when($this->role !== '', fn ($rows) => $rows->filter(fn ($row) => $row->stage->value === $this->role))
            ->when($this->jalur !== '', fn ($rows) => $rows->filter(fn ($row) => $row->evaluation->jalur?->value === $this->jalur))
            ->when($this->grade !== '', fn ($rows) => $rows->filter(fn ($row) => $row->evaluation->grade?->value === $this->grade))
            ->when($search !== '', fn ($rows) => $rows->filter(fn ($row) => str_contains(
                mb_strtolower($row->evaluation->pyd->name.' '.$row->evaluation->pyd->staff_no.' '.$row->evaluation->pyd->department?->name), $search,
            )))
            ->values();
    }

    #[Computed]
    public function rows(): Collection
    {
        $turnOrder = ['action' => 0, 'waiting' => 1, 'done' => 2];
        $rows = $this->filtered->when($this->state !== '', fn ($rows) => $rows->where('state', $this->state));

        $sorted = match ($this->sortBy) {
            'name' => $rows->sortBy(fn ($row) => $row->evaluation->pyd->name, SORT_NATURAL | SORT_FLAG_CASE),
            'submitted' => $rows->sortBy(fn ($row) => $row->evaluation->submitted_at?->timestamp ?? 0),
            'mark' => $rows->sortBy(fn ($row) => $row->mark ?? -1),
            default => $rows->sortBy([
                fn ($a, $b) => $turnOrder[$a->state] <=> $turnOrder[$b->state],
                fn ($a, $b) => strcmp($a->evaluation->pyd->name, $b->evaluation->pyd->name),
            ]),
        };

        return ($this->sortBy !== 'turn' && $this->sortDirection === 'desc' ? $sorted->reverse() : $sorted)->values();
    }

    #[Computed]
    public function tabs(): array
    {
        $byState = $this->filtered->countBy('state');

        return [
            '' => ['Semua', $this->filtered->count()],
            'action' => ['Perlu dinilai', $byState['action'] ?? 0],
            'waiting' => ['Menunggu PP1', $byState['waiting'] ?? 0],
            'done' => ['Selesai', $byState['done'] ?? 0],
        ];
    }

    #[Computed]
    public function draftCount(): int
    {
        return $this->assigned->where('state', 'draft')->count();
    }

    #[Computed]
    public function activeFilters(): int
    {
        return collect([$this->role, $this->jalur, $this->grade])->filter(fn ($v) => $v !== '')->count();
    }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = $column === 'mark' || $column === 'submitted' ? 'desc' : 'asc';
        }

        unset($this->rows);
    }

    public function clearFilters(): void
    {
        $this->reset('role', 'jalur', 'grade', 'search');
        $this->forget();
    }

    public function stateBadge(string $state, ReviewStage $stage): array
    {
        return match ($state) {
            'action' => [$this->cycle?->windowIsOpen($stage->value) ? 'Perlu dinilai' : 'Tempoh ditutup', 'amber'],
            'waiting' => ['Menunggu PP1', 'zinc'],
            default => ['Selesai', 'emerald'],
        };
    }

    public function updated(string $property): void
    {
        if ($property === 'cycleId') {
            unset($this->cycle, $this->assigned);
        }

        $this->forget();
    }

    private function forget(): void
    {
        unset($this->submitted, $this->filtered, $this->rows, $this->tabs, $this->activeFilters, $this->draftCount);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <flux:breadcrumbs>
                <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>e-LNPT</flux:breadcrumbs.item>
                <flux:breadcrumbs.item>Penilaian PYD</flux:breadcrumbs.item>
            </flux:breadcrumbs>
            <flux:heading size="xl" level="1" class="mt-3">Penilaian PYD</flux:heading>
            <flux:text class="mt-1">Pensyarah yang anda nilai sebagai PP1 atau PP2{{ $this->cycle ? ' dalam '.$this->cycle->title : '' }}.</flux:text>
        </div>

        @if ($this->cycles->count() > 1)
            <flux:select wire:model.live="cycleId" class="sm:max-w-56">
                @foreach ($this->cycles as $cycle)
                    <flux:select.option value="{{ $cycle->id }}">{{ $cycle->title }}</flux:select.option>
                @endforeach
            </flux:select>
        @endif
    </div>

    @if (! $this->cycle)
        <flux:callout icon="information-circle" text="Anda belum ditetapkan sebagai PP1 atau PP2 bagi mana-mana PYD." />
    @else
        <flux:card class="flex flex-col gap-4">
            {{-- Tabs with counts --}}
            <div class="flex flex-wrap gap-x-1 border-b border-zinc-200 dark:border-white/10" role="tablist">
                @foreach ($this->tabs as $key => [$label, $count])
                    <button
                        type="button"
                        role="tab"
                        wire:key="tab-{{ $key ?: 'all' }}"
                        wire:click="$set('state', '{{ $key }}')"
                        aria-selected="{{ $state === $key ? 'true' : 'false' }}"
                        @class([
                            '-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors',
                            'border-accent text-zinc-900 dark:text-white' => $state === $key,
                            'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-white' => $state !== $key,
                        ])
                    >
                        {{ $label }}
                        <span @class([
                            'rounded px-1.5 py-0.5 text-xs tabular-nums leading-none',
                            'bg-accent text-accent-foreground' => $state === $key,
                            'bg-zinc-100 text-zinc-600 dark:bg-white/10 dark:text-zinc-300' => $state !== $key,
                        ])>{{ $count }}</span>
                    </button>
                @endforeach
            </div>

            {{-- Search and filters --}}
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari nama, no. staf atau jabatan" class="sm:max-w-80" clearable />
                <flux:spacer />

                <flux:dropdown position="bottom" align="end">
                    <flux:button icon="funnel" icon:trailing="chevron-down">
                        Filter
                        @if ($this->activeFilters)
                            <flux:badge size="sm" color="emerald" class="ms-1">{{ $this->activeFilters }}</flux:badge>
                        @endif
                    </flux:button>

                    <flux:menu class="min-w-56">
                        <flux:menu.group heading="Peranan anda">
                            <flux:menu.radio.group wire:model.live="role">
                                <flux:menu.radio value="">Semua</flux:menu.radio>
                                <flux:menu.radio value="pp1">Sebagai PP1</flux:menu.radio>
                                <flux:menu.radio value="pp2">Sebagai PP2</flux:menu.radio>
                            </flux:menu.radio.group>
                        </flux:menu.group>
                        <flux:menu.group heading="Jalur">
                            <flux:menu.radio.group wire:model.live="jalur">
                                <flux:menu.radio value="">Semua jalur</flux:menu.radio>
                                @foreach (\App\Enums\Jalur::cases() as $option)
                                    <flux:menu.radio value="{{ $option->value }}">{{ $option->value }} · {{ $option->label() }}</flux:menu.radio>
                                @endforeach
                            </flux:menu.radio.group>
                        </flux:menu.group>
                        <flux:menu.group heading="Gred">
                            <flux:menu.radio.group wire:model.live="grade">
                                <flux:menu.radio value="">Semua gred</flux:menu.radio>
                                @foreach (\App\Enums\Grade::cases() as $option)
                                    <flux:menu.radio value="{{ $option->value }}">{{ $option->value }}</flux:menu.radio>
                                @endforeach
                            </flux:menu.radio.group>
                        </flux:menu.group>
                        @if ($this->activeFilters || $search !== '')
                            <flux:menu.group>
                                <flux:menu.item icon="x-mark" wire:click="clearFilters">Kosongkan penapis</flux:menu.item>
                            </flux:menu.group>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            </div>

            {{-- Table --}}
            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable :sorted="$sortBy === 'name'" :direction="$sortDirection" wire:click="sort('name')">PYD</flux:table.column>
                    <flux:table.column>Jabatan</flux:table.column>
                    <flux:table.column>Gred</flux:table.column>
                    <flux:table.column>Jalur</flux:table.column>
                    <flux:table.column>Peranan</flux:table.column>
                    <flux:table.column sortable :sorted="$sortBy === 'submitted'" :direction="$sortDirection" wire:click="sort('submitted')">Dihantar</flux:table.column>
                    <flux:table.column>Keadaan</flux:table.column>
                    <flux:table.column align="end" sortable :sorted="$sortBy === 'mark'" :direction="$sortDirection" wire:click="sort('mark')">Markah anda</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @forelse ($this->rows as $row)
                        @php($evaluation = $row->evaluation)
                        @php([$label, $color] = $this->stateBadge($row->state, $row->stage))
                        <flux:table.row wire:key="row-{{ $evaluation->id }}">
                            <flux:table.cell>
                                <div class="flex items-center gap-3">
                                    <flux:avatar size="sm" :name="$evaluation->pyd->name" color="auto" />
                                    <div class="min-w-0">
                                        <div class="truncate font-medium text-zinc-800 dark:text-white">{{ $evaluation->pyd->name }}</div>
                                        <div class="text-xs text-zinc-500">{{ $evaluation->pyd->staff_no }} · {{ $evaluation->pyd->position ?? 'Pensyarah' }}</div>
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-44 truncate">{{ $evaluation->pyd->department?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ $evaluation->grade?->value }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($evaluation->jalur)
                                    <span title="{{ $evaluation->jalur->label() }}">{{ $evaluation->jalur->value }}</span>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$row->stage === \App\Enums\ReviewStage::Pp1 ? 'sky' : 'violet'">{{ strtoupper($row->stage->value) }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $evaluation->submitted_at?->format('d/m/Y') ?? '—' }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$color">{{ $label }}</flux:badge></flux:table.cell>
                            <flux:table.cell align="end" class="font-medium tabular-nums text-zinc-800 dark:text-white">{{ $row->mark !== null ? number_format($row->mark, 2) : '—' }}</flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($row->state === 'waiting')
                                    <flux:button size="sm" variant="ghost" disabled>Menunggu</flux:button>
                                @elseif ($row->state === 'action' && $this->cycle->windowIsOpen($row->stage->value))
                                    <flux:button size="sm" variant="primary" :href="route('review.show', $evaluation)" wire:navigate>Nilai</flux:button>
                                @else
                                    <flux:button size="sm" variant="ghost" :href="route('review.show', $evaluation)" wire:navigate>Lihat</flux:button>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row>
                            <flux:table.cell colspan="9" class="py-8 text-center text-zinc-500">Tiada PYD yang sepadan.</flux:table.cell>
                        </flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>

            <flux:text size="sm">
                Menunjukkan {{ $this->rows->count() }} daripada {{ $this->submitted->count() }} PYD yang telah menghantar.
                @if ($this->draftCount)
                    {{ $this->draftCount }} PYD masih mengisi LNPT dan akan muncul di sini selepas dihantar.
                @endif
            </flux:text>
        </flux:card>
    @endif
</div>
