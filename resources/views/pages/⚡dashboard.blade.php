<?php

use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\ReviewStage;
use App\Models\Cycle;
use App\Models\Evaluation;
use App\Models\EvaluationResult;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Home for staff: "what do I need to do now?". The full lists live on Penilaian PYD.
|  - stat cards: my LNPT, my records or mark, the stage open now, and, for evaluators, their workload;
|  - my published results (score stats, this cycle and earlier ones), once HR has published;
|  - the cycle's PYD / PP1 / PP2 periods;
|  - for evaluators: only the PYD waiting for their evaluation now (a few, oldest first).
*/
new #[Title('Utama')] class extends Component {
    /** How many waiting PYD the dashboard lists; the rest are on Penilaian PYD. */
    public const ACTION_LIMIT = 5;

    /** HR and admins work in the admin panel; this page is for PYD and evaluators. */
    public function mount(): void
    {
        if (Auth::user()->managesLnpt()) {
            $this->redirect(Auth::user()->homeUrl());
        }
    }

    #[Computed]
    public function user(): User
    {
        return Auth::user()->load('department', 'faculty');
    }

    /** The cycle to show: the newest open one the user is part of, else the newest one. */
    #[Computed]
    public function cycle(): ?Cycle
    {
        $mine = fn ($q) => $q->where('user_id', Auth::id())->orWhere('pp1_id', Auth::id())->orWhere('pp2_id', Auth::id());

        return Cycle::query()->where('status', CycleStatus::Open)->whereHas('evaluations', $mine)->latest('period_start')->first()
            ?? Cycle::query()->whereHas('evaluations', $mine)->latest('period_start')->first()
            ?? Cycle::query()->where('status', CycleStatus::Open)->latest('period_start')->first();
    }

    #[Computed]
    public function myEvaluation(): ?Evaluation
    {
        return $this->cycle
            ? Evaluation::query()->whereBelongsTo($this->cycle)->where('user_id', Auth::id())
                ->with(['pp1', 'pp2', 'cycle'])
                ->withCount(['records' => fn ($q) => $q->whereNull('criterion_key')])
                ->first()
            : null;
    }

    /** How many components of my LNPT have at least one record. */
    #[Computed]
    public function myComponentsWithRecords(): int
    {
        return $this->myEvaluation?->records()->whereNull('criterion_key')->distinct('component_id')->count('component_id') ?? 0;
    }

    /** The final mark HR published (frozen at publication), once it is published. */
    #[Computed]
    public function myResult(): ?EvaluationResult
    {
        return $this->myEvaluation?->status === EvaluationStatus::Published
            ? $this->myEvaluation->result
            : null;
    }

    /** My published results, newest cycle first (frozen marks only, never live ones). */
    #[Computed]
    public function myResults(): Collection
    {
        return EvaluationResult::query()
            ->whereHas('evaluation', fn ($q) => $q->where('user_id', Auth::id())->where('status', EvaluationStatus::Published))
            ->with('evaluation.cycle')
            ->get()
            ->sortByDesc(fn (EvaluationResult $r) => $r->evaluation->cycle->period_start)
            ->values();
    }

    /** Lecturers this user evaluates in the cycle, with their stage and state. */
    #[Computed]
    public function assigned(): Collection
    {
        if (! $this->cycle) {
            return collect();
        }

        return Evaluation::query()->whereBelongsTo($this->cycle)->assignedTo($this->user)
            ->with(['pyd', 'cycle'])
            ->get()
            ->map(fn (Evaluation $evaluation) => (object) [
                'evaluation' => $evaluation,
                'stage' => $evaluation->stageFor($this->user),
                'state' => $evaluation->reviewStateFor($this->user),
            ]);
    }

    #[Computed]
    public function counts(): array
    {
        $byState = $this->assigned->countBy('state');
        $action = $this->assigned->where('state', 'action');

        return [
            'total' => $this->assigned->count(),
            'submitted' => $this->assigned->where('state', '!=', 'draft')->count(),
            'action' => $byState['action'] ?? 0,
            'action_pp1' => $action->filter(fn ($r) => $r->stage === ReviewStage::Pp1)->count(),
            'action_pp2' => $action->filter(fn ($r) => $r->stage === ReviewStage::Pp2)->count(),
            'waiting' => $byState['waiting'] ?? 0,
            'done' => $byState['done'] ?? 0,
            'draft' => $byState['draft'] ?? 0,
        ];
    }

    /** PYD waiting for this user's evaluation, longest-waiting first. */
    #[Computed]
    public function actionRows(): Collection
    {
        return $this->assigned
            ->where('state', 'action')
            ->each(function ($row) {
                // Waiting since: the PYD's submission for PP1, PP1's submission for PP2.
                $row->since = $row->stage === ReviewStage::Pp1
                    ? $row->evaluation->submitted_at
                    : $row->evaluation->pp1_submitted_at;
            })
            ->sortBy(fn ($row) => $row->since?->getTimestamp() ?? PHP_INT_MAX)
            ->take(self::ACTION_LIMIT)
            ->values();
    }

    /** One stage's period: dates and whether it is open now. */
    public function window(string $stage): array
    {
        $cycle = $this->cycle;
        $opens = $cycle->opensOn($stage);
        $closes = $cycle->closesOn($stage);

        [$label, $color] = match (true) {
            $cycle->status === CycleStatus::Draft => ['Belum dibuka', 'zinc'],
            $cycle->status === CycleStatus::Closed => ['Ditutup', 'zinc'],
            $opens !== null && now()->lt($opens) => ['Belum dibuka', 'amber'],
            $closes !== null && now()->gt($closes) => ['Ditutup', 'red'],
            default => ['Dibuka', 'emerald'],
        };

        return [
            'label' => $label,
            'color' => $color,
            'opens' => $opens?->format('d/m/Y') ?? 'Tiada had',
            'closes' => $closes?->format('d/m/Y') ?? 'Tiada had',
            'closes_short' => $closes?->format('d/m/Y'),
        ];
    }

    public function statusColor(EvaluationStatus $status): string
    {
        return match ($status) {
            EvaluationStatus::Draft => 'zinc',
            EvaluationStatus::Submitted, EvaluationStatus::Pp1Done => 'amber',
            EvaluationStatus::Pp2Done => 'sky',
            EvaluationStatus::Published => 'emerald',
        };
    }

}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    @php($user = $this->user)
    @php($cycle = $this->cycle)
    @php($mine = $this->myEvaluation)
    @php($counts = $this->counts)
    @php($isEvaluator = $counts['total'] > 0)

    {{-- Breadcrumb, title and actions --}}
    <div class="flex flex-col gap-4">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item>e-LNPT</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>Utama</flux:breadcrumbs.item>
        </flux:breadcrumbs>

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-4">
                <flux:avatar size="lg" :name="$user->name" color="auto" />
                <div class="min-w-0">
                    <flux:heading size="xl" level="1">Selamat datang, {{ $user->name }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ $user->position ?? 'Kakitangan' }}@if ($user->grade) · {{ $user->grade->value }}@endif
                        @if ($user->department) · {{ $user->department->name }}@endif
                        · No. staf {{ $user->staff_no }}
                    </flux:text>
                </div>
            </div>

            <div class="flex shrink-0 gap-2">
                @if ($isEvaluator)
                    <flux:button :href="route('review.index')" wire:navigate>Penilaian PYD</flux:button>
                @endif
                @if ($mine)
                    <flux:button variant="primary" :href="route('lnpt.fill', $mine)" wire:navigate>
                        {{ $mine->status === \App\Enums\EvaluationStatus::Draft ? 'Isi LNPT saya' : 'Lihat LNPT saya' }}
                    </flux:button>
                @endif
            </div>
        </div>
    </div>

    {{-- Stat cards --}}
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <flux:card class="p-4!">
            <flux:text size="sm">LNPT saya</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="text-lg font-semibold text-zinc-800 dark:text-white">{{ $mine?->status->label() ?? 'Belum dibuka oleh HR' }}</span>
                @if ($mine?->jalur)
                    <flux:badge size="sm" color="zinc" :title="$mine->jalur->label()">{{ $mine->jalur->value }}</flux:badge>
                @endif
            </div>
        </flux:card>

        <flux:card class="p-4!">
            <flux:text size="sm">{{ $this->myResult ? 'Markah akhir' : 'Rekod pencapaian' }}</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($result = $this->myResult)
                    <span class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ number_format((float) $result->total, 2) }}</span>
                    <flux:badge size="sm" color="emerald">Diterbitkan</flux:badge>
                @else
                    <span class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $mine?->records_count ?? 0 }}</span>
                    @if ($mine)
                        <flux:badge size="sm" color="zinc">{{ $this->myComponentsWithRecords }} komponen</flux:badge>
                    @endif
                @endif
            </div>
        </flux:card>

        @php($pydWindow = $cycle ? $this->window('pyd') : null)
        <flux:card class="p-4!">
            <flux:text size="sm">Tempoh PYD</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="text-lg font-semibold text-zinc-800 dark:text-white">{{ $pydWindow['label'] ?? '—' }}</span>
                @if ($pydWindow['closes_short'] ?? null)
                    <flux:badge size="sm" :color="$pydWindow['color']">tutup {{ $pydWindow['closes_short'] }}</flux:badge>
                @endif
            </div>
        </flux:card>

        <flux:card class="p-4!">
            <flux:text size="sm">Perlu dinilai</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $counts['action'] }}</span>
                @if ($counts['action'])
                    {{-- Same colours as the PP1 / PP2 role badges in the tables --}}
                    @if ($counts['action_pp1'])
                        <flux:badge size="sm" color="sky">PP1 · {{ $counts['action_pp1'] }}</flux:badge>
                    @endif
                    @if ($counts['action_pp2'])
                        <flux:badge size="sm" color="violet">PP2 · {{ $counts['action_pp2'] }}</flux:badge>
                    @endif
                @elseif (! $isEvaluator)
                    <flux:badge size="sm" color="zinc">Bukan penilai</flux:badge>
                @endif
            </div>
        </flux:card>

        <flux:card class="p-4!">
            <flux:text size="sm">Selesai dinilai</flux:text>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $counts['done'] }} <span class="text-sm font-normal text-zinc-500">/ {{ $counts['total'] }}</span></span>
                @if ($counts['draft'])
                    <flux:badge size="sm" color="zinc">{{ $counts['draft'] }} masih draf</flux:badge>
                @elseif ($isEvaluator && $counts['done'] === $counts['total'])
                    <flux:badge size="sm" color="emerald">Lengkap</flux:badge>
                @endif
            </div>
        </flux:card>
    </div>

    {{-- My published results: score stats only (no eligibility messages) --}}
    @if ($this->myResults->isNotEmpty())
        @php($latest = $this->myResults->first())
        <flux:card class="flex flex-col gap-5">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <flux:heading size="lg" level="2">Keputusan LNPT saya</flux:heading>
                    <flux:text size="sm">{{ $latest->evaluation->cycle->title }} · diterbitkan {{ $latest->evaluation->published_at?->format('d/m/Y') }}</flux:text>
                </div>
                <div class="flex gap-2">
                    <flux:button size="sm" icon="printer" :href="route('lnpt.slip', $latest->evaluation)" target="_blank">Slip keputusan</flux:button>
                    <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('lnpt.fill', $latest->evaluation)" wire:navigate>Lihat butiran</flux:button>
                </div>
            </div>

            <div class="grid gap-5 sm:grid-cols-4">
                @foreach ([['TERAS', $latest->teras, 60], ['JALUR', $latest->jalur, 40], ['Bonus', $latest->bonus, null], ['Markah akhir', $latest->total, 100]] as [$label, $value, $max])
                    <div class="flex flex-col gap-2">
                        <flux:text size="sm">{{ $label }}</flux:text>
                        <div @class(['text-2xl font-semibold tabular-nums', 'text-accent-content' => $label === 'Markah akhir', 'text-zinc-800 dark:text-white' => $label !== 'Markah akhir'])>
                            {{ number_format((float) $value, 2) }}
                            @if ($max)<span class="text-sm font-normal text-zinc-500">/ {{ $max }}</span>@endif
                        </div>
                        @if ($max)
                            <flux:progress :value="min(100, (float) $value / $max * 100)" />
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($this->myResults->count() > 1)
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Kitaran</flux:table.column>
                        <flux:table.column>Jalur</flux:table.column>
                        <flux:table.column align="end">TERAS</flux:table.column>
                        <flux:table.column align="end">JALUR</flux:table.column>
                        <flux:table.column align="end">Bonus</flux:table.column>
                        <flux:table.column align="end">Markah akhir</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->myResults as $past)
                            <flux:table.row wire:key="result-{{ $past->id }}">
                                <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $past->evaluation->cycle->title }}</flux:table.cell>
                                <flux:table.cell>{{ $past->evaluation->jalur?->value ?? '—' }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ number_format((float) $past->teras, 2) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ number_format((float) $past->jalur, 2) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ number_format((float) $past->bonus, 2) }}</flux:table.cell>
                                <flux:table.cell align="end" class="font-medium tabular-nums text-zinc-800 dark:text-white">{{ number_format((float) $past->total, 2) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    @endif

    {{-- Cycle periods --}}
    @if ($cycle)
        <flux:card class="flex flex-col gap-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <flux:heading size="lg" level="2">{{ $cycle->title }}</flux:heading>
                    <flux:text size="sm">Tempoh pencapaian {{ $cycle->period_start?->format('d/m/Y') }} – {{ $cycle->period_end?->format('d/m/Y') }} · TERAS 60% + JALUR 40%</flux:text>
                </div>
                <flux:badge size="sm" :color="$cycle->status === \App\Enums\CycleStatus::Open ? 'emerald' : 'zinc'">Kitaran {{ Str::lower($cycle->status->label()) }}</flux:badge>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Peringkat</flux:table.column>
                    <flux:table.column>Dibuka</flux:table.column>
                    <flux:table.column>Ditutup</flux:table.column>
                    <flux:table.column>Status</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach (['pyd' => 'PYD mengisi LNPT', 'pp1' => 'PP1 menilai', 'pp2' => 'PP2 menilai'] as $stage => $title)
                        @php($window = $this->window($stage))
                        <flux:table.row wire:key="window-{{ $stage }}">
                            <flux:table.cell class="font-medium text-zinc-800 dark:text-white">{{ $title }}</flux:table.cell>
                            <flux:table.cell>{{ $window['opens'] }}</flux:table.cell>
                            <flux:table.cell>{{ $window['closes'] }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$window['color']">{{ $window['label'] }}</flux:badge></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif

    {{-- Evaluator: only what needs action now. Everything else is on Penilaian PYD. --}}
    @if ($isEvaluator)
        <flux:card class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <flux:heading size="lg" level="2">Perlu tindakan anda</flux:heading>
                    <flux:text size="sm">PYD yang menunggu penilaian anda, paling lama menunggu dahulu.</flux:text>
                </div>
                <flux:button size="sm" variant="ghost" icon-trailing="arrow-right" :href="route('review.index')" wire:navigate>
                    Lihat semua ({{ $counts['submitted'] }})
                </flux:button>
            </div>

            @if ($this->actionRows->isEmpty())
                <flux:text class="py-2">Tiada penilaian menunggu tindakan anda.</flux:text>
            @else
                <div class="flex flex-col divide-y divide-zinc-800/10 dark:divide-white/10">
                    @foreach ($this->actionRows as $row)
                        <div class="flex items-center gap-3 py-3" wire:key="task-{{ $row->evaluation->id }}">
                            <flux:avatar size="sm" :name="$row->evaluation->pyd->name" color="auto" />
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium text-zinc-800 dark:text-white">{{ $row->evaluation->pyd->name }}</div>
                                <div class="text-xs text-zinc-500">
                                    {{ $row->evaluation->pyd->staff_no }} · {{ $row->evaluation->grade?->value }}@if ($row->evaluation->jalur) · {{ $row->evaluation->jalur->value }}@endif
                                    @if ($row->since) · menunggu sejak {{ $row->since->format('d/m/Y') }}@endif
                                </div>
                            </div>
                            <flux:badge size="sm" :color="$row->stage === \App\Enums\ReviewStage::Pp1 ? 'sky' : 'violet'">{{ strtoupper($row->stage->value) }}</flux:badge>
                            <flux:button size="sm" variant="primary" :href="route('review.show', $row->evaluation)" wire:navigate>Nilai</flux:button>
                        </div>
                    @endforeach
                </div>

                @if ($counts['action'] > $this->actionRows->count())
                    <flux:text size="sm">
                        dan {{ $counts['action'] - $this->actionRows->count() }} lagi —
                        <flux:link :href="route('review.index', ['keadaan' => 'action'])" wire:navigate>lihat semua yang perlu dinilai</flux:link>.
                    </flux:text>
                @endif
            @endif
        </flux:card>
    @endif
</div>
