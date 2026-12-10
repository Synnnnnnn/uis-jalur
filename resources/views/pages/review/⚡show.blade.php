<?php

use App\Actions\Evaluations\SubmitReview;
use App\Enums\Jalur;
use App\Enums\RecordSource;
use App\Enums\ReviewStage;
use App\Enums\ReviewStatus;
use App\Enums\ScoringMethod;
use App\Models\Component as RubricComponent;
use App\Models\ComponentReview;
use App\Models\Evaluation;
use App\Models\Record;
use App\Models\RecordReview;
use App\Scoring\EvaluationScorer;
use App\Scoring\ScoreResult;
use App\Support\RecordForm;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| PP1 or PP2 evaluates one PYD (as in the prototype, each evaluates the whole LNPT):
|  - every record: Sah / Tidak sah (a reason is required when rejecting);
|  - judgement components (scored by average): a 1..5 score per record or criterion;
|  - J2-A2: one overall impact score; a component without records: confirm "tiada rekod".
| Every choice is saved as soon as it is made. PP2 sees PP1's decisions beside their own.
| Submitting locks this evaluator's part; the final mark combines PP1 and PP2 (cycle weight).
*/
new #[Title('Penilaian PYD')] class extends Component {
    public Evaluation $evaluation;

    #[Locked]
    public string $stage = 'pp1';

    #[Url(as: 'bahagian', except: 'ringkasan')]
    public string $section = 'ringkasan';

    /** [recordId][componentId] => ['status' => 'valid'|'invalid'|'', 'score' => '1'..'5'|'', 'note' => string] */
    public array $decisions = [];

    /** [componentId] => ['empty' => bool, 'overall' => string] */
    public array $componentDecisions = [];

    public function mount(Evaluation $evaluation): void
    {
        $stage = $evaluation->stageFor(Auth::user());

        // Only this PYD's PP1 or PP2, and only after the PYD has submitted (drafts stay private).
        abort_unless($stage instanceof ReviewStage, 403);
        Gate::authorize('view-evaluation', $evaluation);

        $this->evaluation = $evaluation->load('cycle', 'pyd.department', 'pyd.faculty', 'pp1', 'pp2');
        $this->stage = $stage->value;
        $this->loadDecisions();
    }

    // ------------------------------------------------------------------ data

    #[Computed]
    public function reviewStage(): ReviewStage
    {
        return ReviewStage::from($this->stage);
    }

    #[Computed]
    public function canReview(): bool
    {
        return Gate::allows('review-evaluation', $this->evaluation);
    }

    /** TERAS, the PYD's jalur, and bonus only when the cycle enables it. */
    #[Computed]
    public function components(): Collection
    {
        return RubricComponent::query()
            ->applicableTo($this->evaluation)
            ->when(! $this->evaluation->cycle->setting('bonus_enabled'), fn ($q) => $q->where('group_code', '!=', 'B'))
            ->get();
    }

    #[Computed]
    public function records(): Collection
    {
        return $this->evaluation->records()->with(['attachments', 'reviews'])->orderBy('id')->get()->groupBy('component_id');
    }

    #[Computed]
    public function componentReviews(): Collection
    {
        return $this->evaluation->componentReviews()->get();
    }

    /** This evaluator's own marks so far (from their own decisions only). */
    #[Computed]
    public function result(): ScoreResult
    {
        return app(EvaluationScorer::class)->score($this->evaluation->fresh(), $this->reviewStage);
    }

    /** PP1's marks, shown to PP2. */
    #[Computed]
    public function pp1Result(): ?ScoreResult
    {
        return $this->reviewStage === ReviewStage::Pp2
            ? app(EvaluationScorer::class)->score($this->evaluation->fresh(), ReviewStage::Pp1)
            : null;
    }

    #[Computed]
    public function sections(): array
    {
        return ['ringkasan', ...$this->components->pluck('code')->all(), 'hantar'];
    }

    #[Computed]
    public function current(): string
    {
        return in_array($this->section, $this->sections, true) ? $this->section : 'ringkasan';
    }

    #[Computed]
    public function currentComponent(): ?RubricComponent
    {
        return $this->components->firstWhere('code', $this->current);
    }

    // --------------------------------------------------------------- helpers

    /** The records a component scores: its own, or another component's (II-B, IV-B, J2-B2). */
    public function sourceRecords(RubricComponent $component): Collection
    {
        $sourceId = $component->shares_records_of
            ? $this->components->firstWhere('code', $component->shares_records_of)?->id
            : $component->id;

        $records = $this->records->get($sourceId, collect());

        return $component->criteria
            ? $records->sortBy(fn (Record $r) => (int) $r->criterion_key)->values()
            : $records->values();
    }

    public function componentReview(RubricComponent $component, ReviewStage $stage): ?ComponentReview
    {
        return $this->componentReviews->first(fn (ComponentReview $r) => (int) $r->component_id === (int) $component->id && $r->stage === $stage);
    }

    public function needsScore(RubricComponent $component): bool
    {
        return $component->method === ScoringMethod::Average;
    }

    /** Mark so far, maximum, and whether this evaluator has finished the component. */
    public function standing(RubricComponent $component): array
    {
        $item = $this->result->items[$component->code] ?? null;
        $pending = collect($this->result->incomplete)->contains(fn (string $i) => str_starts_with($i, $component->code.' / '));

        return ['mark' => $item?->mark ?? 0.0, 'max' => $item?->max ?? 0.0, 'done' => ! $pending];
    }

    public function sectionLabel(string $key): string
    {
        $component = $this->components->firstWhere('code', $key);

        return match (true) {
            $key === 'ringkasan' => 'Ringkasan',
            $key === 'hantar' => 'Hantar penilaian',
            $component !== null => "{$component->code} · {$component->title}",
            default => $key,
        };
    }

    public function navGroupTitle(string $group): string
    {
        $jalur = Jalur::tryFrom($group);

        return $jalur ? "JALUR {$jalur->value}" : ($group === 'B' ? 'BONUS' : "TERAS {$group}");
    }

    public function groupTitle(string $group): string
    {
        $jalur = Jalur::tryFrom($group);

        return $jalur
            ? "JALUR · {$jalur->value} {$jalur->label()}"
            : ($group === 'B' ? 'Bonus' : "TERAS · Bahagian {$group}: ".(config("lnpt.groups.{$group}") ?? ''));
    }

    /** One line summarising a record's fields, e.g. "Peranan: Ketua · Indeks: Scopus". */
    public function summary(RubricComponent $component, Record $record): string
    {
        return collect(RecordForm::fields($component))
            ->reject(fn (array $f) => in_array($f['key'], ['title', 'session'], true))
            ->map(function (array $f) use ($record) {
                $value = $record->field($f['key']);

                return filled($value) ? $f['label'].': '.Str::limit((string) $value, 80) : null;
            })
            ->filter()
            ->implode(' · ');
    }

    /** "1–5" options, with the rubric's words where the component has them. */
    public function scoreOptions(RubricComponent $component): array
    {
        return collect([5, 4, 3, 2, 1])
            ->mapWithKeys(fn (int $s) => [$s => isset($component->rubric[$s]) ? "{$s} · ".Str::limit($component->rubric[$s], 70) : (string) $s])
            ->all();
    }

    // ------------------------------------------------------------ navigation

    public function goTo(string $section): void
    {
        $this->section = in_array($section, $this->sections, true) ? $section : 'ringkasan';
        unset($this->current, $this->currentComponent);
    }

    public function step(int $direction): void
    {
        $keys = $this->sections;
        $index = (int) array_search($this->current, $keys, true);

        $this->goTo($keys[max(0, min(count($keys) - 1, $index + $direction))]);
    }

    public function updatedSection(string $value): void
    {
        $this->goTo($value);
    }

    // ---------------------------------------------------------------- saving

    /** Fill the form state from this evaluator's saved decisions. */
    private function loadDecisions(): void
    {
        foreach ($this->components as $component) {
            foreach ($this->sourceRecords($component) as $record) {
                $review = $record->reviewBy($this->reviewStage, $component->id);

                $this->decisions[$record->id][$component->id] = [
                    'status' => $review?->status->value ?? '',
                    'score' => $review?->score ? (string) $review->score : '',
                    'note' => (string) ($review?->note ?? ''),
                ];
            }

            $componentReview = $this->componentReview($component, $this->reviewStage);

            $this->componentDecisions[$component->id] = [
                'empty' => (bool) $componentReview?->empty_confirmed,
                'overall' => $componentReview?->overall_score !== null ? (string) (float) $componentReview->overall_score : '',
            ];
        }
    }

    /** A record decision changed: "decisions.{recordId}.{componentId}.{field}". */
    public function updatedDecisions(mixed $value, string $key): void
    {
        [$recordId, $componentId] = array_map('intval', explode('.', $key));

        $this->authorizeReview();

        $component = $this->components->firstWhere('id', $componentId);
        abort_if($component === null, 404);

        $record = $this->sourceRecords($component)->firstWhere('id', $recordId);
        abort_if($record === null, 404);

        $decision = $this->decisions[$recordId][$componentId] ?? [];
        $status = ReviewStatus::tryFrom((string) ($decision['status'] ?? ''));
        $score = in_array((string) ($decision['score'] ?? ''), ['1', '2', '3', '4', '5'], true) ? (int) $decision['score'] : null;

        // Choosing a score means the record is accepted.
        if ($status === null && $score !== null) {
            $status = ReviewStatus::Valid;
        }

        if ($status === null) {
            return;
        }

        // A rejected record, or a formula component, has no score.
        if ($status === ReviewStatus::Invalid || ! $this->needsScore($component)) {
            $score = null;
        }

        $note = Str::limit(trim((string) ($decision['note'] ?? '')), 2000, '');

        RecordReview::updateOrCreate(
            ['record_id' => $record->id, 'component_id' => $component->id, 'stage' => $this->reviewStage],
            ['reviewer_id' => Auth::id(), 'status' => $status, 'score' => $score, 'note' => $note !== '' ? $note : null],
        );

        $this->decisions[$recordId][$componentId] = ['status' => $status->value, 'score' => $score ? (string) $score : '', 'note' => $note];
        $this->forgetResults();
    }

    /** A component-level decision changed: "componentDecisions.{componentId}.empty|overall". */
    public function updatedComponentDecisions(mixed $value, string $key): void
    {
        [$componentId] = array_map('intval', explode('.', $key));

        $this->authorizeReview();

        $component = $this->components->firstWhere('id', $componentId);
        abort_if($component === null, 404);

        $decision = $this->componentDecisions[$componentId] ?? [];
        $overall = is_numeric($decision['overall'] ?? null) ? (float) $decision['overall'] : null;

        if ($component->method === ScoringMethod::Impact && $overall !== null && ! in_array($overall, [1.0, 2.0, 3.0, 4.0, 5.0], true)) {
            $overall = null;
        }

        if ($component->method === ScoringMethod::Bonus && $overall !== null) {
            $overall = max(0.0, min($overall, $component->weightFor($this->evaluation->grade->value)));
        }

        ComponentReview::updateOrCreate(
            ['evaluation_id' => $this->evaluation->id, 'component_id' => $component->id, 'stage' => $this->reviewStage],
            ['reviewer_id' => Auth::id(), 'empty_confirmed' => (bool) ($decision['empty'] ?? false), 'overall_score' => $overall],
        );

        $this->forgetResults();
    }

    public function submit(SubmitReview $submitter): void
    {
        $this->authorizeReview();

        // Throws a ValidationException listing what is missing under "submit".
        $submitter->handle($this->evaluation, Auth::user());

        $this->evaluation->refresh();
        unset($this->canReview);
        $this->forgetResults();

        Flux::toast(variant: 'success', text: $this->reviewStage === ReviewStage::Pp1
            ? 'Penilaian PP1 dihantar. PP2 kini boleh menilai.'
            : 'Penilaian PP2 dihantar. Keputusan akan diterbitkan oleh HR.');
    }

    private function forgetResults(): void
    {
        unset($this->result, $this->pp1Result, $this->records, $this->componentReviews);
    }

    private function authorizeReview(): void
    {
        Gate::authorize('review-evaluation', $this->evaluation);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    @php($result = $this->result)
    @php($pp1Result = $this->pp1Result)
    @php($current = $this->current)
    @php($disabled = ! $this->canReview)

    {{-- Header --}}
    <div class="overflow-hidden rounded-xl bg-accent p-6 text-accent-foreground shadow-sm">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <a href="{{ route('review.index') }}" wire:navigate class="mb-3 inline-flex items-center gap-1 text-xs text-white/80 hover:text-white">
                    <flux:icon.arrow-left variant="micro" /> Penilaian PYD
                </a>
                <div class="text-xs uppercase tracking-wide text-white/80">
                    Penilaian sebagai {{ strtoupper($stage) }} · {{ $evaluation->cycle->title }}
                </div>
                <div class="mt-1 text-2xl font-semibold">{{ $evaluation->pyd->name }}</div>
                <div class="mt-1 text-sm text-white/90">
                    {{ $evaluation->pyd->staff_no }} · {{ $evaluation->grade?->value }}
                    · {{ $evaluation->jalur ? $evaluation->jalur->value.' '.$evaluation->jalur->label() : 'Jalur belum dipilih' }}
                    · sasaran {{ (float) $evaluation->teaching_target }} jam
                </div>
                <div class="mt-1 text-xs text-white/80">
                    {{ $evaluation->pyd->department?->name }} · PP1: {{ $evaluation->pp1?->name ?? '—' }} · PP2: {{ $evaluation->pp2?->name ?? '—' }}
                </div>
            </div>

            <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                <span class="inline-flex w-fit items-center rounded-md bg-white/15 px-2 py-1 text-xs font-medium">{{ $evaluation->status->label() }}</span>
                <div class="sm:text-end">
                    <div class="text-xs text-white/80">Markah anda setakat ini</div>
                    <div class="text-2xl font-semibold tabular-nums">{{ number_format($result->base(), 2) }}</div>
                    <div class="text-xs text-white/80 tabular-nums">TERAS {{ number_format($result->teras, 2) }} / 60 · JALUR {{ number_format($result->jalur, 2) }} / 40</div>
                </div>
            </div>
        </div>
    </div>

    @if ($disabled)
        @php($state = $evaluation->reviewStateFor(auth()->user()))
        <flux:callout icon="lock-closed" :color="$state === 'done' ? 'zinc' : 'amber'">
            <flux:callout.heading>
                @if ($state === 'done')
                    Penilaian anda telah dihantar
                @elseif ($state === 'waiting')
                    Menunggu PP1 menghantar penilaian
                @else
                    Tempoh penilaian {{ strtoupper($stage) }} tidak dibuka
                @endif
            </flux:callout.heading>
            <flux:callout.text>
                Anda boleh melihat LNPT ini, tetapi tidak boleh mengubah penilaian.
                @if ($state === 'action' && $notice = $evaluation->cycle->windowNotice($stage))
                    <br>{{ $notice }}
                @endif
            </flux:callout.text>
        </flux:callout>
    @endif

    @php($navItem = 'flex w-full items-start gap-2 rounded-lg px-3 py-2 text-start text-sm transition-colors')
    @php($navIdle = 'text-zinc-500 hover:bg-zinc-800/[4%] hover:text-zinc-800 dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white')
    @php($navActive = 'bg-accent/10 font-medium text-accent-content dark:bg-white/[7%]')

    <div class="grid items-start gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]">
        {{-- Phone: sections as a dropdown --}}
        <div class="lg:hidden">
            <flux:select wire:model.live="section" label="Bahagian">
                @foreach ($this->sections as $key)
                    <flux:select.option value="{{ $key }}">{{ $this->sectionLabel($key) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        {{-- Sidebar --}}
        <aside class="hidden lg:sticky lg:top-6 lg:block">
            <flux:card class="max-h-[calc(100vh-3rem)] overflow-y-auto p-2!">
                <flux:navlist>
                    <button type="button" wire:click="goTo('ringkasan')" @class([$navItem, $current === 'ringkasan' ? $navActive : $navIdle])>
                        <flux:icon.squares-2x2 variant="mini" class="mt-px shrink-0" />
                        <span class="flex-1">Ringkasan</span>
                    </button>

                    @foreach ($this->components->groupBy('group_code') as $group => $components)
                        <flux:navlist.group :heading="$this->navGroupTitle($group)" class="mt-3" wire:key="nav-group-{{ $group }}">
                            @foreach ($components as $component)
                                @php($standing = $this->standing($component))
                                <button type="button" wire:key="nav-{{ $component->code }}" wire:click="goTo('{{ $component->code }}')" @class([$navItem, $current === $component->code ? $navActive : $navIdle])>
                                    <span class="flex-1 leading-snug"><span class="font-medium">{{ $component->code }}</span> · {{ $component->title }}</span>
                                    <span @class([
                                        'mt-px shrink-0 rounded px-1.5 py-0.5 text-[11px] leading-none tabular-nums',
                                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300' => $standing['done'],
                                        'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300' => ! $standing['done'],
                                    ])>{{ number_format($standing['mark'], 1) }}/{{ $standing['max'] + 0 }}</span>
                                </button>
                            @endforeach
                        </flux:navlist.group>
                    @endforeach

                    <flux:navlist.group heading="HANTAR" class="mt-3">
                        <button type="button" wire:click="goTo('hantar')" @class([$navItem, $current === 'hantar' ? $navActive : $navIdle])>
                            <flux:icon.paper-airplane variant="mini" class="mt-px shrink-0" />
                            <span class="flex-1">Hantar penilaian</span>
                            @if ($result->isComplete())
                                <flux:icon.check-circle variant="mini" class="mt-px shrink-0 text-emerald-600 dark:text-emerald-400" />
                            @endif
                        </button>
                    </flux:navlist.group>
                </flux:navlist>
            </flux:card>
        </aside>

        <main class="flex min-w-0 flex-col gap-4" wire:loading.class="opacity-60" wire:target="goTo,step,section">
            @if ($current === 'ringkasan')
                {{-- Summary --}}
                <flux:card class="flex flex-col gap-4">
                    <div>
                        <flux:heading size="lg" level="2">Ringkasan penilaian</flux:heading>
                        <flux:text class="mt-1">
                            Nilai setiap komponen: sahkan rekod PYD, beri skor 1–5 bagi komponen yang dinilai secara pertimbangan,
                            dan sahkan komponen yang tiada rekod. Setiap pilihan disimpan serta-merta.
                            @if ($stage === 'pp2') Keputusan PP1 dipaparkan sebagai rujukan; anda menilai sendiri. @endif
                        </flux:text>
                    </div>

                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Komponen</flux:table.column>
                            <flux:table.column align="end">Rekod PYD</flux:table.column>
                            @if ($pp1Result)
                                <flux:table.column align="end">Markah PP1</flux:table.column>
                            @endif
                            <flux:table.column align="end">Markah anda</flux:table.column>
                            <flux:table.column>Keadaan</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->components as $component)
                                @php($standing = $this->standing($component))
                                <flux:table.row wire:key="summary-{{ $component->code }}">
                                    <flux:table.cell class="whitespace-normal">
                                        <button type="button" wire:click="goTo('{{ $component->code }}')" class="text-start hover:underline">
                                            <span class="font-medium text-zinc-800 dark:text-white">{{ $component->code }}</span> · {{ $component->title }}
                                        </button>
                                    </flux:table.cell>
                                    <flux:table.cell align="end">{{ $component->shares_records_of ? '↳ '.$component->shares_records_of : $this->sourceRecords($component)->count() }}</flux:table.cell>
                                    @if ($pp1Result)
                                        <flux:table.cell align="end" class="tabular-nums">{{ number_format($pp1Result->items[$component->code]->mark ?? 0, 2) }}</flux:table.cell>
                                    @endif
                                    <flux:table.cell align="end" class="tabular-nums font-medium text-zinc-800 dark:text-white">{{ number_format($standing['mark'], 2) }} / {{ $standing['max'] + 0 }}</flux:table.cell>
                                    <flux:table.cell>
                                        <flux:badge size="sm" :color="$standing['done'] ? 'emerald' : 'amber'">{{ $standing['done'] ? 'Lengkap' : 'Belum lengkap' }}</flux:badge>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>

                @if ($result->warnings)
                    <flux:callout icon="exclamation-triangle" color="amber">
                        <flux:callout.heading>Amaran</flux:callout.heading>
                        <flux:callout.text>
                            <ul class="list-disc space-y-1 ps-5">
                                @foreach ($result->warnings as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        </flux:callout.text>
                    </flux:callout>
                @endif

            @elseif ($current === 'hantar')
                {{-- Submit --}}
                <flux:card class="flex flex-col gap-4">
                    <div>
                        <flux:heading size="lg" level="2">Hantar penilaian {{ strtoupper($stage) }}</flux:heading>
                        <flux:text class="mt-1">
                            Selepas dihantar, penilaian anda dikunci.
                            {{ $stage === 'pp1' ? 'PP2 kemudian menilai LNPT ini.' : 'HR kemudian menerbitkan markah akhir (gabungan PP1 dan PP2).' }}
                        </flux:text>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div><flux:text size="sm">TERAS</flux:text><flux:heading size="xl" class="tabular-nums">{{ number_format($result->teras, 2) }} <span class="text-sm font-normal text-zinc-500">/ 60</span></flux:heading></div>
                        <div><flux:text size="sm">JALUR</flux:text><flux:heading size="xl" class="tabular-nums">{{ number_format($result->jalur, 2) }} <span class="text-sm font-normal text-zinc-500">/ 40</span></flux:heading></div>
                        <div><flux:text size="sm">Jumlah anda</flux:text><flux:heading size="xl" class="tabular-nums text-accent-content">{{ number_format($result->base(), 2) }}</flux:heading></div>
                    </div>

                    @if (! $result->isComplete())
                        <flux:callout icon="exclamation-circle" color="amber">
                            <flux:callout.heading>Belum lengkap ({{ count($result->incomplete) }})</flux:callout.heading>
                            <flux:callout.text>
                                <ul class="list-disc space-y-1 ps-5">
                                    @foreach (array_slice($result->incomplete, 0, 15) as $item)
                                        <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                            </flux:callout.text>
                        </flux:callout>
                    @endif

                    @error('submit')
                        <flux:callout icon="exclamation-circle" color="red" :text="$message" />
                    @enderror

                    @if ($this->canReview)
                        <div class="flex">
                            <flux:button variant="primary" icon="paper-airplane" wire:click="submit" :disabled="! $result->isComplete()" wire:confirm="Hantar penilaian? Anda tidak boleh mengubahnya selepas ini.">
                                Hantar penilaian
                            </flux:button>
                        </div>
                    @endif
                </flux:card>

            @elseif ($component = $this->currentComponent)
                {{-- One component --}}
                @php($indicator = $component->grade_indicators[$evaluation->grade?->value] ?? null)
                @php($sourceRecords = $this->sourceRecords($component))
                @php($standing = $this->standing($component))

                <flux:card class="flex flex-col gap-4" wire:key="section-{{ $component->code }}">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <flux:text size="sm" class="text-accent-content">{{ $this->groupTitle($component->group_code) }}</flux:text>
                            <flux:heading size="lg" level="2" class="mt-1">{{ $component->code }} · {{ $component->title }}</flux:heading>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <flux:badge size="sm">Maks {{ $component->weightFor($evaluation->grade?->value ?? '') }} markah</flux:badge>
                                @if ($component->minimum_records)
                                    <flux:badge size="sm" color="amber">Minimum {{ $component->minimum_records }} aktiviti</flux:badge>
                                @endif
                                <flux:badge size="sm" :color="$this->needsScore($component) ? 'sky' : 'zinc'">{{ $this->needsScore($component) ? 'Skor 1–5 oleh penilai' : 'Dikira mengikut formula' }}</flux:badge>
                            </div>
                        </div>
                        <div class="text-end">
                            <flux:text size="sm">Markah anda</flux:text>
                            <flux:heading size="xl" class="tabular-nums">{{ number_format($standing['mark'], 2) }} <span class="text-sm font-normal text-zinc-500">/ {{ $standing['max'] + 0 }}</span></flux:heading>
                            @if ($pp1Result)
                                <flux:text size="sm" class="tabular-nums">PP1: {{ number_format($pp1Result->items[$component->code]->mark ?? 0, 2) }}</flux:text>
                            @endif
                        </div>
                    </div>

                    @if ($component->help)
                        <flux:text>{{ $component->help }}</flux:text>
                    @endif
                    @if ($indicator)
                        <flux:text size="sm"><span class="font-medium text-zinc-800 dark:text-white">Indikator gred PYD:</span> {{ $indicator }}</flux:text>
                    @endif
                    @if ($detail = $result->items[$component->code]->detail ?? null)
                        <flux:text size="sm"><span class="font-medium text-zinc-800 dark:text-white">Pengiraan:</span> {{ $detail }}</flux:text>
                    @endif

                    @if ($component->rubric)
                        <details class="group overflow-hidden rounded-lg border border-zinc-200 dark:border-white/10" @if ($this->needsScore($component)) open @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold text-accent-content [&::-webkit-details-marker]:hidden">
                                <flux:icon.chevron-right variant="micro" class="transition-transform group-open:rotate-90" />
                                Rubrik penilaian · skor 1–5
                            </summary>
                            <table class="w-full border-t border-zinc-200 text-sm dark:border-white/10">
                                <thead class="bg-zinc-50 text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-white/5 dark:text-zinc-400">
                                    <tr>
                                        <th scope="col" class="w-16 px-4 py-2 text-start">Skor</th>
                                        <th scope="col" class="px-4 py-2 text-start">Deskripsi instrumen</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-200 dark:divide-white/10">
                                    @foreach (collect($component->rubric)->sortKeysDesc() as $score => $description)
                                        <tr wire:key="rubric-{{ $component->code }}-{{ $score }}">
                                            <td class="px-4 py-3 align-top font-semibold text-accent-content">{{ $score }}</td>
                                            <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">{{ $description }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </details>
                    @endif
                </flux:card>

                <flux:card class="flex flex-col gap-4">
                    <div class="flex items-center justify-between gap-3">
                        <flux:heading>Penilaian anda</flux:heading>
                        <flux:text size="sm" wire:loading.remove wire:target="decisions,componentDecisions">Disimpan automatik</flux:text>
                        <flux:text size="sm" wire:loading wire:target="decisions,componentDecisions">Menyimpan...</flux:text>
                    </div>

                    @if ($component->shares_records_of)
                        <flux:callout icon="link" :text="'Komponen ini menilai rekod '.$component->shares_records_of.' dari sudut '.Str::lower($component->title).'. Beri keputusan anda bagi setiap rekod di bawah.'" />
                    @endif

                    {{-- J2-A2: one overall score; bonus: the proposed amount --}}
                    @if (in_array($component->method, [\App\Enums\ScoringMethod::Impact, \App\Enums\ScoringMethod::Bonus], true))
                        @php($pp1Overall = $pp1Result ? $this->componentReview($component, \App\Enums\ReviewStage::Pp1)?->overall_score : null)
                        <div class="grid gap-3 sm:grid-cols-2">
                            @if ($component->method === \App\Enums\ScoringMethod::Impact)
                                <flux:select wire:model.live="componentDecisions.{{ $component->id }}.overall" :disabled="$disabled" label="Skor impak keseluruhan" :description="'Laluan impak '.($evaluation->impact_path ?? '—').'. Diberi hanya jika sekurang-kurangnya satu rekod sah.'" placeholder="Pilih skor...">
                                    @foreach (config('lnpt.impact_paths.'.($evaluation->impact_path ?? 'A'), []) as $level => $text)
                                        <flux:select.option value="{{ $level }}">{{ $level }} · {{ Str::limit($text, 80) }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                <flux:input type="number" step="0.1" min="0" :max="$component->weightFor($evaluation->grade->value)" wire:model.blur="componentDecisions.{{ $component->id }}.overall" :disabled="$disabled" label="Cadangan bonus" :description="'Had '.$component->weightFor($evaluation->grade->value).' markah. Diluluskan oleh HR semasa penerbitan.'" />
                            @endif
                            @if ($pp1Result)
                                <div class="rounded-lg border border-dashed border-zinc-300 p-3 text-sm dark:border-white/15">
                                    <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">PP1</div>
                                    <div class="mt-1 font-medium text-zinc-800 dark:text-white">{{ $pp1Overall !== null ? (float) $pp1Overall : '—' }}</div>
                                </div>
                            @endif
                        </div>
                    @endif

                    @forelse ($sourceRecords as $record)
                        @php($key = "decisions.{$record->id}.{$component->id}")
                        @php($mine = $this->decisions[$record->id][$component->id] ?? ['status' => '', 'score' => '', 'note' => ''])
                        @php($pp1Review = $pp1Result ? $record->reviewBy(\App\Enums\ReviewStage::Pp1, $component->id) : null)

                        <div wire:key="review-{{ $record->id }}-{{ $component->id }}" class="grid gap-4 rounded-lg border border-zinc-200 p-4 lg:grid-cols-[minmax(0,1fr)_18rem] dark:border-zinc-700">
                            {{-- What the PYD entered --}}
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-zinc-800 dark:text-white">{{ $record->title ?: 'Rekod' }}</span>
                                    @if ($record->session)
                                        <span class="text-sm text-zinc-500">· Sesi {{ $record->session }}</span>
                                    @endif
                                    @if ($record->source !== \App\Enums\RecordSource::Manual)
                                        <flux:badge size="sm" color="sky">{{ $record->source->label() }}</flux:badge>
                                    @endif
                                </div>
                                @if ($summary = $this->summary($component->shares_records_of ? $this->components->firstWhere('code', $component->shares_records_of) : $component, $record))
                                    <flux:text size="sm">{{ $summary }}</flux:text>
                                @endif
                                @if ($record->evidence)
                                    <flux:text size="sm" class="break-words">Bukti: {{ $record->evidence }}</flux:text>
                                @endif
                                @foreach ($record->attachments as $attachment)
                                    <div wire:key="att-{{ $attachment->id }}">
                                        <flux:link :href="route('attachments.download', $attachment)" class="text-sm">
                                            <flux:icon.paper-clip variant="micro" class="inline" /> {{ $attachment->original_name }}
                                        </flux:link>
                                    </div>
                                @endforeach
                                @if (blank($record->evidence) && $record->attachments->isEmpty())
                                    <flux:badge size="sm" color="red">Tiada bukti</flux:badge>
                                @endif
                            </div>

                            {{-- The evaluator's decision --}}
                            <div class="flex flex-col gap-3">
                                @if ($pp1Result)
                                    <div class="rounded-lg border border-dashed border-zinc-300 p-3 text-sm dark:border-white/15">
                                        <div class="text-xs font-medium uppercase tracking-wide text-zinc-500">Keputusan PP1</div>
                                        @if ($pp1Review)
                                            <div class="mt-1 flex items-center gap-2">
                                                <flux:badge size="sm" :color="$pp1Review->isValid() ? 'emerald' : 'red'">{{ $pp1Review->status->label() }}</flux:badge>
                                                @if ($pp1Review->score)
                                                    <span class="font-medium text-zinc-800 dark:text-white">Skor {{ $pp1Review->score }}</span>
                                                @endif
                                            </div>
                                            @if ($pp1Review->note)
                                                <div class="mt-1 text-zinc-600 dark:text-zinc-300">{{ $pp1Review->note }}</div>
                                            @endif
                                        @else
                                            <div class="mt-1 text-zinc-500">—</div>
                                        @endif
                                    </div>
                                @endif

                                <flux:radio.group wire:model.live="{{ $key }}.status" variant="segmented" :disabled="$disabled" size="sm">
                                    <flux:radio value="valid" label="Sah" icon="check" />
                                    <flux:radio value="invalid" label="Tidak sah" icon="x-mark" />
                                </flux:radio.group>

                                @if ($this->needsScore($component) && $mine['status'] !== 'invalid')
                                    <flux:select wire:model.live="{{ $key }}.score" :disabled="$disabled" placeholder="Skor 1–5..." size="sm">
                                        @foreach ($this->scoreOptions($component) as $value => $label)
                                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                @endif

                                <flux:textarea
                                    wire:model.blur="{{ $key }}.note"
                                    :disabled="$disabled"
                                    rows="2"
                                    resize="none"
                                    :placeholder="$mine['status'] === 'invalid' ? 'Sebab tidak sah (wajib)' : 'Catatan (pilihan)'"
                                    :invalid="$mine['status'] === 'invalid' && trim($mine['note']) === ''"
                                />
                            </div>
                        </div>
                    @empty
                        @unless ($component->method === \App\Enums\ScoringMethod::Bonus)
                            <div class="flex flex-col gap-3 rounded-lg border border-dashed border-zinc-300 p-4 dark:border-white/15">
                                <flux:text>PYD tidak merekodkan pencapaian bagi komponen ini.</flux:text>
                                <flux:field variant="inline">
                                    <flux:checkbox wire:model.live="componentDecisions.{{ $component->id }}.empty" :disabled="$disabled" />
                                    <flux:label>Saya sahkan tiada rekod untuk komponen ini (markah 0).</flux:label>
                                </flux:field>
                                @if ($pp1Result)
                                    <flux:text size="sm">PP1: {{ $this->componentReview($component, \App\Enums\ReviewStage::Pp1)?->empty_confirmed ? 'telah mengesahkan tiada rekod' : '—' }}</flux:text>
                                @endif
                            </div>
                        @endunless
                    @endforelse
                </flux:card>
            @endif

            {{-- Previous / next --}}
            @php($position = array_search($current, $this->sections, true))
            @php($previousKey = $this->sections[$position - 1] ?? null)
            @php($nextKey = $this->sections[$position + 1] ?? null)

            <flux:card class="flex items-center gap-3 p-3!">
                @if ($previousKey)
                    <flux:button variant="ghost" icon="arrow-left" wire:click="step(-1)" class="max-w-[45%]">
                        <span class="truncate">{{ $this->sectionLabel($previousKey) }}</span>
                    </flux:button>
                @endif
                <flux:spacer />
                @if ($nextKey)
                    <flux:button variant="primary" icon:trailing="arrow-right" wire:click="step(1)" class="max-w-[45%]">
                        <span class="truncate">{{ $nextKey === 'hantar' ? 'Hantar penilaian' : 'Seterusnya' }}</span>
                    </flux:button>
                @endif
            </flux:card>
        </main>
    </div>
</div>
