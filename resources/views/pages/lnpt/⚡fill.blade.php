<?php

use App\Actions\Evaluations\SubmitEvaluation;
use App\Enums\EvaluationStatus;
use App\Enums\Jalur;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Component as RubricComponent;
use App\Models\Evaluation;
use App\Models\Record;
use App\Support\RecordForm;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/*
| The PYD's own LNPT. The jalur and teaching target are set by HR (agreed between the PYD and
| PP1/PPP at the start of the year); the PYD only picks the J2-A2 impact path. Add achievements with evidence under
| each component, then submit to PP1. Marks are not shown here; the PYD sees them only after
| the admin publishes (same rule as the prototype).
|
| Layout: a sidebar of sections (Profil, every TERAS and JALUR component, Semakan & hantar) and
| one section shown at a time. The open section is kept in the URL (?bahagian=III-A), so refresh
| and the back button keep the lecturer's place. Records save as soon as the pop-up is saved.
*/
new #[Title('LNPT saya')] class extends Component {
    use WithFileUploads;

    public Evaluation $evaluation;

    // Profile (jalur and target are HR's; the PYD only chooses the J2 impact path)
    public ?string $impactPath = null;

    // Record pop-up (ids are set by the server only)
    #[Locked]
    public ?int $componentId = null;

    #[Locked]
    public ?int $recordId = null;

    public array $form = [];
    public string $evidence = '';
    public $upload = null;

    // Submission
    public bool $declare = false;

    // Which section is open: "profil", a component code such as "III-A", or "hantar".
    #[Url(as: 'bahagian', except: 'profil')]
    public string $section = 'profil';

    public function mount(Evaluation $evaluation): void
    {
        // This page is only for the PYD. Evaluators get their own pages.
        abort_unless($evaluation->stageFor(Auth::user()) === 'pyd', 403);

        $this->evaluation = $evaluation->load('cycle', 'pyd.faculty', 'pp1', 'pp2');
        $this->impactPath = $evaluation->impact_path;
    }

    // ------------------------------------------------------------------ data

    #[Computed]
    public function canEdit(): bool
    {
        return Gate::allows('fill-evaluation', $this->evaluation);
    }

    /** TERAS, the chosen jalur, and bonus (only when the cycle enables it), in rubric order. */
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
        return $this->evaluation->records()->with('attachments')->orderBy('id')->get()->groupBy('component_id');
    }

    #[Computed]
    public function activeComponent(): ?RubricComponent
    {
        return $this->componentId ? $this->components->firstWhere('id', $this->componentId) : null;
    }

    #[Computed]
    public function editingRecord(): ?Record
    {
        return $this->recordId ? $this->evaluation->records()->with('attachments')->find($this->recordId) : null;
    }

    /** Fields of the component being edited in the pop-up. */
    #[Computed]
    public function fields(): array
    {
        return $this->activeComponent ? RecordForm::fields($this->activeComponent, $this->evaluation) : [];
    }

    /** Components that take records, and how many of them have at least one. */
    #[Computed]
    public function progress(): array
    {
        $own = $this->components->filter(fn (RubricComponent $c) => $c->shares_records_of === null && ! $c->isBonus());
        $done = $own->filter(fn (RubricComponent $c) => $this->records->get($c->id, collect())
            ->contains(fn (Record $r) => $r->criterion_key === null || filled($r->evidence) || $r->attachments->isNotEmpty()));

        return ['done' => $done->count(), 'total' => $own->count()];
    }

    // -------------------------------------------------------------- sections

    /** Section keys in order. TERAS is open from the start; jalur components appear once HR sets the jalur. @return list<string> */
    #[Computed]
    public function sections(): array
    {
        return ['profil', ...$this->components->pluck('code')->all(), 'hantar'];
    }

    /** The open section, falling back to the profile if the URL names one that doesn't apply. */
    #[Computed]
    public function current(): string
    {
        return in_array($this->section, $this->sections, true) ? $this->section : 'profil';
    }

    #[Computed]
    public function currentComponent(): ?RubricComponent
    {
        return $this->components->firstWhere('code', $this->current);
    }

    public function goTo(string $section): void
    {
        $this->section = in_array($section, $this->sections, true) ? $section : 'profil';
        unset($this->current, $this->currentComponent);
    }

    /** Previous (-1) or next (+1) section. */
    public function step(int $direction): void
    {
        $keys = $this->sections;
        $index = (int) array_search($this->current, $keys, true);

        $this->goTo($keys[max(0, min(count($keys) - 1, $index + $direction))]);
    }

    /** The small phone dropdown sets $section directly. */
    public function updatedSection(string $value): void
    {
        $this->goTo($value);
    }

    public function sectionLabel(string $key): string
    {
        $component = $this->components->firstWhere('code', $key);

        return match (true) {
            $key === 'profil' => 'Profil & sasaran',
            $key === 'hantar' => 'Semakan & hantar',
            $component !== null => "{$component->code} · {$component->title}",
            default => $key,
        };
    }

    /** Short sidebar heading: TERAS I, JALUR J3, BONUS. */
    public function navGroupTitle(string $group): string
    {
        $jalur = Jalur::tryFrom($group);

        return $jalur ? "JALUR {$jalur->value}" : ($group === 'B' ? 'BONUS' : "TERAS {$group}");
    }

    /**
     * Where a component stands, for the sidebar and the review table:
     * text   "2 rekod", "3/4 bukti" (criteria), "guna II-A" (shared records)
     * done   has what it needs to be reviewed
     * issues records still missing evidence
     *
     * @return array{text: string, done: bool, issues: int}
     */
    public function standing(RubricComponent $component): array
    {
        if ($component->shares_records_of) {
            return ['text' => "guna {$component->shares_records_of}", 'done' => true, 'issues' => 0];
        }

        $rows = $this->records->get($component->id, collect());
        $hasEvidence = fn (Record $r) => filled($r->evidence) || $r->attachments->isNotEmpty();

        if ($component->criteria) {
            $filled = $rows->filter($hasEvidence)->count();

            return ['text' => "{$filled}/{$rows->count()} bukti", 'done' => $rows->isNotEmpty() && $filled === $rows->count(), 'issues' => 0];
        }

        $issues = $rows->reject($hasEvidence)->count();

        return ['text' => $rows->count().' rekod', 'done' => $rows->isNotEmpty() && $issues === 0, 'issues' => $issues];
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

    public function statusColor(): string
    {
        return match ($this->evaluation->status) {
            EvaluationStatus::Draft => 'zinc',
            EvaluationStatus::Submitted, EvaluationStatus::Pp1Done => 'amber',
            EvaluationStatus::Pp2Done => 'sky',
            EvaluationStatus::Published => 'emerald',
        };
    }

    // --------------------------------------------------------------- profile

    /** The PYD's only profile choice: the J2-A2 impact path (J2 only). Jalur and target are HR's. */
    public function saveProfile(): void
    {
        $this->authorizeFill();
        abort_unless($this->evaluation->jalur === Jalur::J2, 403);

        $this->validate(
            ['impactPath' => ['required', Rule::in(['A', 'B'])]],
            [],
            ['impactPath' => 'laluan impak'],
        );

        $this->evaluation->update(['impact_path' => $this->impactPath]);

        AuditLog::record('evaluation.profile_saved', $this->evaluation, ['impact_path' => $this->impactPath]);

        Flux::toast(variant: 'success', text: 'Laluan impak disimpan.');
    }

    // --------------------------------------------------------------- records

    public function openRecord(int $componentId, ?int $recordId = null): void
    {
        $this->authorizeFill();

        $component = $this->components->firstWhere('id', $componentId);
        abort_if($component === null || $component->shares_records_of !== null, 404);

        $record = $recordId
            ? $this->evaluation->records()->where('component_id', $component->id)->findOrFail($recordId)
            : null;

        // Fixed-criteria rows (I-C, V-A) already exist; they can be filled in, not added.
        abort_if($component->criteria && $record === null, 404);

        $this->componentId = $component->id;
        $this->recordId = $record?->id;
        $this->form = RecordForm::fill($component, $record);
        $this->evidence = (string) ($record?->evidence ?? '');
        $this->upload = null;
        $this->resetValidation();
        unset($this->activeComponent, $this->editingRecord, $this->fields);

        Flux::modal('record-form')->show();
    }

    public function saveRecord(): void
    {
        $this->authorizeFill();

        $component = $this->activeComponent;
        abort_if($component === null, 404);

        $this->validate(
            RecordForm::rules($component, $this->evaluation) + [
                'evidence' => ['nullable', 'string', 'max:10000'],
                'upload' => ['nullable', 'file', 'max:8192', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,ppt,pptx'],
            ],
            [],
            RecordForm::attributeNames($component) + ['evidence' => 'bukti', 'upload' => 'lampiran'],
        );

        $attributes = RecordForm::attributes($component, $this->form);
        $evidence = trim($this->evidence) ?: null;

        if ($record = $this->editingRecord) {
            // A criterion row keeps its criterion as title; only its details and evidence change.
            $record->update($component->criteria
                ? ['data' => $attributes['data'], 'evidence' => $evidence]
                : [...$attributes, 'evidence' => $evidence]);
        } else {
            $record = Record::create([
                ...$attributes,
                'evaluation_id' => $this->evaluation->id,
                'component_id' => $component->id,
                'evidence' => $evidence,
            ]);
        }

        if ($this->upload) {
            $record->attachments()->create([
                'uploaded_by' => Auth::id(),
                'disk' => 'local',
                'path' => $this->upload->store("evidence/{$this->evaluation->id}", 'local'),
                'original_name' => $this->upload->getClientOriginalName(),
                'mime_type' => $this->upload->getMimeType(),
                'size' => $this->upload->getSize(),
            ]);
        }

        $this->reset('componentId', 'recordId', 'form', 'evidence', 'upload');
        unset($this->records, $this->progress, $this->activeComponent, $this->editingRecord, $this->fields);

        Flux::modal('record-form')->close();
        Flux::toast(variant: 'success', text: 'Rekod disimpan.');
    }

    public function deleteRecord(int $recordId): void
    {
        $this->authorizeFill();

        $this->evaluation->records()->whereNull('criterion_key')->findOrFail($recordId)->delete();
        unset($this->records, $this->progress);

        Flux::toast(text: 'Rekod dipadam.');
    }

    public function deleteAttachment(int $attachmentId): void
    {
        $this->authorizeFill();

        Attachment::query()
            ->whereHas('record', fn ($q) => $q->where('evaluation_id', $this->evaluation->id))
            ->findOrFail($attachmentId)
            ->delete();

        unset($this->records, $this->progress, $this->editingRecord);
    }

    // ------------------------------------------------------------ submission

    public function submit(SubmitEvaluation $submitter): void
    {
        $this->authorizeFill();

        $this->validate(['declare' => ['accepted']], [
            'declare.accepted' => 'Sila tandakan perakuan sebelum menghantar.',
        ]);

        // Throws a ValidationException listing every problem under "submit".
        $submitter->handle($this->evaluation->fresh());

        $this->evaluation->refresh();
        unset($this->canEdit);

        Flux::toast(variant: 'success', text: 'LNPT dihantar kepada PP1.');
    }

    private function authorizeFill(): void
    {
        Gate::authorize('fill-evaluation', $this->evaluation);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    {{-- Header --}}
    <div class="overflow-hidden rounded-xl bg-accent p-6 text-accent-foreground shadow-sm">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <a href="{{ route('dashboard') }}" wire:navigate class="mb-3 inline-flex items-center gap-1 text-xs text-white/80 hover:text-white">
                    <flux:icon.arrow-left variant="micro" /> Utama
                </a>
                <div class="text-xs uppercase tracking-wide text-white/80">
                    PYD{{ $evaluation->pyd->faculty ? ' · '.$evaluation->pyd->faculty->code : '' }} · {{ $evaluation->cycle->title }}
                </div>
                <div class="mt-1 text-2xl font-semibold">{{ $evaluation->pyd->name }}</div>
                <div class="mt-1 text-sm text-white/90">
                    {{ $evaluation->grade?->value ?? 'Gred belum ditetapkan' }}
                    · {{ $evaluation->jalur ? $evaluation->jalur->value.' '.$evaluation->jalur->label() : 'Jalur belum ditetapkan' }}
                </div>
                <div class="mt-1 text-xs text-white/80">
                    PP1: {{ $evaluation->pp1?->name ?? 'belum ditetapkan' }} · PP2: {{ $evaluation->pp2?->name ?? 'belum ditetapkan' }}
                </div>
            </div>

            <div class="flex shrink-0 flex-col gap-3 sm:items-end">
                <span class="inline-flex w-fit items-center rounded-md bg-white/15 px-2 py-1 text-xs font-medium">{{ $evaluation->status->label() }}</span>
                <div class="sm:text-end">
                    <div class="text-xs text-white/80">LNPT akademik</div>
                    <div class="text-xl font-semibold">TERAS 60 + JALUR 40</div>
                </div>
                <div class="w-full sm:w-56">
                    <div class="mb-1 text-xs text-white/80">{{ $this->progress['done'] }} / {{ $this->progress['total'] }} komponen lengkap</div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-white/20">
                        <div class="h-full rounded-full bg-white" style="width: {{ $this->progress['total'] ? round($this->progress['done'] / $this->progress['total'] * 100) : 0 }}%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($evaluation->status === \App\Enums\EvaluationStatus::Published && $evaluation->result)
        {{-- Published: the frozen final mark (PP1 and PP2 combined, plus any approved bonus). --}}
        @php($published = $evaluation->result)
        <flux:card class="grid gap-4 sm:grid-cols-4">
            <div class="sm:col-span-4 flex items-center gap-2">
                <flux:icon.check-badge class="text-emerald-600 dark:text-emerald-400" />
                <flux:heading size="lg" level="2">Keputusan LNPT diterbitkan</flux:heading>
                <flux:text size="sm" class="ms-auto">{{ $evaluation->published_at?->format('d/m/Y') }}</flux:text>
                <flux:button size="sm" icon="printer" :href="route('lnpt.slip', $evaluation)" target="_blank">Slip keputusan</flux:button>
            </div>
            <div><flux:text size="sm">TERAS</flux:text><div class="text-xl font-semibold tabular-nums">{{ number_format((float) $published->teras, 2) }} <span class="text-sm font-normal text-zinc-500">/ 60</span></div></div>
            <div><flux:text size="sm">JALUR</flux:text><div class="text-xl font-semibold tabular-nums">{{ number_format((float) $published->jalur, 2) }} <span class="text-sm font-normal text-zinc-500">/ 40</span></div></div>
            <div><flux:text size="sm">Bonus</flux:text><div class="text-xl font-semibold tabular-nums">{{ number_format((float) $published->bonus, 2) }}</div></div>
            <div><flux:text size="sm">Markah akhir</flux:text><div class="text-xl font-semibold tabular-nums text-accent-content">{{ number_format((float) $published->total, 2) }}</div></div>
        </flux:card>
    @endif

    @unless ($this->canEdit)
        <flux:callout icon="lock-closed" :color="$evaluation->status === \App\Enums\EvaluationStatus::Draft ? 'amber' : 'zinc'">
            @if ($evaluation->status === \App\Enums\EvaluationStatus::Draft)
                {{-- Say exactly why: not this user's LNPT, cycle not open, period not started or ended. --}}
                @php($cycle = $evaluation->cycle)
                @php($opens = $cycle->opensOn('pyd'))
                @php($closes = $cycle->closesOn('pyd'))
                <flux:callout.heading>
                    @if ($cycle->windowIsOpen('pyd'))
                        LNPT ini hanya boleh diisi oleh PYD
                    @elseif ($cycle->status !== \App\Enums\CycleStatus::Open)
                        Kitaran {{ $cycle->title }} tidak dibuka
                    @elseif ($opens !== null && now()->lt($opens))
                        Tempoh pengisian LNPT bermula pada {{ $opens->format('d/m/Y') }}
                    @else
                        Tempoh penghantaran LNPT telah ditutup{{ $closes ? ' pada '.$closes->format('d/m/Y') : '' }}
                    @endif
                </flux:callout.heading>
                <flux:callout.text>
                    Anda boleh melihat LNPT ini, tetapi tidak boleh mengubah atau menghantarnya.
                    @if ($notice = $cycle->windowNotice('pyd'))
                        <br>{{ $notice }}
                    @endif
                </flux:callout.text>
            @else
                <flux:callout.heading>LNPT telah dihantar</flux:callout.heading>
                <flux:callout.text>Dihantar pada {{ $evaluation->submitted_at?->format('d/m/Y H:i') }}. Rekod tidak boleh diubah. Markah dipaparkan selepas pentadbir menerbitkan keputusan.</flux:callout.text>
            @endif
        </flux:callout>
    @endunless

    @php($current = $this->current)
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
                    <button type="button" wire:click="goTo('profil')" @class([$navItem, $current === 'profil' ? $navActive : $navIdle]) @if ($current === 'profil') aria-current="page" @endif>
                        <flux:icon.user-circle variant="mini" class="mt-px shrink-0" />
                        <span class="flex-1">Profil & sasaran</span>
                        @if ($evaluation->jalur)
                            <flux:icon.check-circle variant="mini" class="mt-px shrink-0 text-emerald-600 dark:text-emerald-400" />
                        @endif
                    </button>

                    @foreach ($this->components->groupBy('group_code') as $group => $components)
                        <flux:navlist.group :heading="$this->navGroupTitle($group)" class="mt-3" wire:key="nav-group-{{ $group }}">
                            @foreach ($components as $component)
                                @php($standing = $this->standing($component))
                                <button
                                    type="button"
                                    wire:key="nav-{{ $component->code }}"
                                    wire:click="goTo('{{ $component->code }}')"
                                    @class([$navItem, $current === $component->code ? $navActive : $navIdle])
                                    @if ($current === $component->code) aria-current="page" @endif
                                >
                                    <span class="flex-1 leading-snug"><span class="font-medium">{{ $component->code }}</span> · {{ $component->title }}</span>
                                    <span @class([
                                        'mt-px shrink-0 rounded px-1.5 py-0.5 text-[11px] leading-none',
                                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300' => $standing['done'],
                                        'bg-amber-100 text-amber-800 dark:bg-amber-400/15 dark:text-amber-300' => ! $standing['done'] && $standing['issues'] > 0,
                                        'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-400' => ! $standing['done'] && $standing['issues'] === 0,
                                    ])>{{ $standing['text'] }}</span>
                                </button>
                            @endforeach
                        </flux:navlist.group>
                    @endforeach

                    @unless ($evaluation->jalur)
                        <flux:text size="sm" class="px-3 py-2">Komponen jalur dipaparkan selepas HR menetapkan jalur anda.</flux:text>
                    @endunless

                    <flux:navlist.group heading="HANTAR" class="mt-3">
                        <button type="button" wire:click="goTo('hantar')" @class([$navItem, $current === 'hantar' ? $navActive : $navIdle]) @if ($current === 'hantar') aria-current="page" @endif>
                            <flux:icon.paper-airplane variant="mini" class="mt-px shrink-0" />
                            <span class="flex-1">Semakan & hantar</span>
                        </button>
                    </flux:navlist.group>
                </flux:navlist>
            </flux:card>
        </aside>

        {{-- The open section --}}
        <main class="flex min-w-0 flex-col gap-4" wire:loading.class="opacity-60" wire:target="goTo,step,section">
            @if ($current === 'profil')
                {{-- Profile: jalur and teaching target (set by HR), impact path (J2, chosen by the PYD) --}}
                <flux:card class="flex flex-col gap-5">
                    <div>
                        <flux:heading size="lg" level="2">Profil dan sasaran tahunan</flux:heading>
                        <flux:text class="mt-1">TERAS (60%) dinilai untuk semua; jalur menentukan 40% lagi. Jalur dan sasaran jam pengajaran dipersetujui antara anda dan PP1 (PPP) pada awal tahun, kemudian direkodkan oleh HR.</flux:text>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <flux:label>Jalur</flux:label>
                            <flux:text class="mt-2 font-medium text-zinc-800 dark:text-white">{{ $evaluation->jalur ? $evaluation->jalur->value.' · '.$evaluation->jalur->label() : 'Belum ditetapkan' }}</flux:text>
                        </div>
                        <div>
                            <flux:label>Sasaran jam pengajaran (I-A)</flux:label>
                            <flux:text class="mt-2">{{ $evaluation->teaching_target ? (float) $evaluation->teaching_target.' jam' : '—' }}</flux:text>
                        </div>
                        <div>
                            <flux:label>Tempoh penilaian</flux:label>
                            <flux:text class="mt-2">{{ $evaluation->cycle->period_start?->format('d/m/Y') }} – {{ $evaluation->cycle->period_end?->format('d/m/Y') }}</flux:text>
                        </div>
                    </div>

                    @unless ($evaluation->jalur)
                        <flux:callout icon="information-circle" color="sky">
                            <flux:callout.heading>Jalur belum ditetapkan oleh HR</flux:callout.heading>
                            <flux:callout.text>Bincang jalur dan sasaran dengan PP1 anda; HR akan merekodkannya. Sementara itu anda boleh mula mengisi bahagian TERAS. LNPT boleh dihantar selepas jalur ditetapkan.</flux:callout.text>
                        </flux:callout>
                    @endunless

                    @if ($evaluation->jalur === \App\Enums\Jalur::J2)
                        @if ($this->canEdit)
                            <flux:radio.group wire:model="impactPath" label="Laluan impak (J2-A2)" description="A: penggunaan atau impak hasil kepada pihak lain. B: tahap pembangunan dan pengesahan hasil penyelidikan.">
                                <flux:radio value="A" label="Laluan A — impak penggunaan" />
                                <flux:radio value="B" label="Laluan B — tahap pembangunan hasil" />
                            </flux:radio.group>
                            <div class="flex">
                                <flux:button variant="primary" wire:click="saveProfile">Simpan laluan impak</flux:button>
                            </div>
                        @else
                            <flux:text>Laluan impak (J2-A2): {{ $evaluation->impact_path ?? '—' }}</flux:text>
                        @endif
                    @endif
                </flux:card>

            @elseif ($current === 'hantar')
                {{-- Review and submit --}}
                <flux:card class="flex flex-col gap-4">
                    <div>
                        <flux:heading size="lg" level="2">Semakan sebelum dihantar</flux:heading>
                        <flux:text class="mt-1">Semak setiap komponen. Klik nama komponen untuk kembali dan melengkapkannya.</flux:text>
                    </div>

                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column>Komponen</flux:table.column>
                            <flux:table.column>Rekod</flux:table.column>
                            <flux:table.column>Keadaan</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->components as $component)
                                @php($standing = $this->standing($component))
                                <flux:table.row wire:key="review-{{ $component->code }}">
                                    <flux:table.cell class="whitespace-normal">
                                        <button type="button" wire:click="goTo('{{ $component->code }}')" class="text-start hover:underline">
                                            <span class="font-medium text-zinc-800 dark:text-white">{{ $component->code }}</span> · {{ $component->title }}
                                        </button>
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $standing['text'] }}</flux:table.cell>
                                    <flux:table.cell>
                                        @if ($component->shares_records_of)
                                            <flux:badge size="sm" color="zinc">Dinilai oleh penilai</flux:badge>
                                        @elseif ($standing['issues'] > 0)
                                            <flux:badge size="sm" color="amber">{{ $standing['issues'] }} tiada bukti</flux:badge>
                                        @elseif ($standing['done'])
                                            <flux:badge size="sm" color="emerald">Lengkap</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">Tiada rekod</flux:badge>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </flux:card>

                @if ($this->canEdit)
                    <flux:card class="flex flex-col gap-4">
                        <div>
                            <flux:heading size="lg" level="2">Hantar kepada PP1</flux:heading>
                            <flux:text class="mt-1">Selepas dihantar, anda tidak boleh mengubah rekod. Sistem menyemak medan wajib, bukti dan potensi pengiraan berganda sebelum menghantar.</flux:text>
                        </div>

                        @if ($errors->has('submit'))
                            <flux:callout icon="exclamation-circle" color="red">
                                <flux:callout.heading>Belum boleh dihantar</flux:callout.heading>
                                <flux:callout.text>
                                    <ul class="list-disc space-y-1 ps-5">
                                        @foreach ($errors->get('submit') as $message)
                                            <li>{{ $message }}</li>
                                        @endforeach
                                    </ul>
                                </flux:callout.text>
                            </flux:callout>
                        @endif

                        <flux:field variant="inline">
                            <flux:checkbox wire:model="declare" />
                            <flux:label>Saya mengaku semua maklumat dan bukti yang dikemukakan adalah benar, dan pencapaian yang sama tidak dikira berulang kali.</flux:label>
                        </flux:field>
                        <flux:error name="declare" />

                        <div class="flex">
                            <flux:button variant="primary" icon="paper-airplane" wire:click="submit" wire:confirm="Hantar LNPT kepada PP1? Anda tidak boleh mengubahnya selepas ini.">
                                Hantar LNPT
                            </flux:button>
                        </div>
                    </flux:card>
                @endif

            @elseif ($component = $this->currentComponent)
                {{-- One component --}}
                @php($rows = $this->records->get($component->id, collect()))
                @php($indicator = $component->grade_indicators[$evaluation->grade?->value] ?? null)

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
                                @if ($component->criteria)
                                    <flux:badge size="sm" color="sky">Dinilai mengikut kriteria</flux:badge>
                                @endif
                            </div>
                        </div>

                        @if ($this->canEdit && $component->shares_records_of === null && ! $component->criteria)
                            <flux:button variant="primary" size="sm" icon="plus" wire:click="openRecord({{ $component->id }})">Tambah rekod</flux:button>
                        @endif
                    </div>

                    @if ($component->help)
                        <flux:text>{{ $component->help }}</flux:text>
                    @endif

                    @if ($indicator)
                        <flux:text size="sm"><span class="font-medium text-zinc-800 dark:text-white">Indikator gred anda:</span> {{ $indicator }}</flux:text>
                    @endif

                    @if ($component->rubric)
                        <details class="group overflow-hidden rounded-lg border border-zinc-200 dark:border-white/10" open>
                            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold text-accent-content [&::-webkit-details-marker]:hidden">
                                <flux:icon.chevron-right variant="micro" class="transition-transform group-open:rotate-90" />
                                Rubrik penilaian · skor 1–5
                            </summary>

                            <table class="w-full border-t border-zinc-200 text-sm dark:border-white/10">
                                <thead class="bg-zinc-50 text-start text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-white/5 dark:text-zinc-400">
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

                <flux:card class="flex flex-col gap-3">
                    <flux:heading>{{ $component->criteria ? 'Kriteria dan bukti' : 'Rekod pencapaian' }}</flux:heading>

                    @if ($component->shares_records_of)
                        <flux:callout icon="link">
                            <flux:callout.text>
                                Tiada rekod baharu diperlukan. Penilai menilai komponen ini berdasarkan rekod
                                <button type="button" wire:click="goTo('{{ $component->shares_records_of }}')" class="font-medium underline">{{ $component->shares_records_of }}</button>.
                            </flux:callout.text>
                        </flux:callout>
                    @else
                        <div class="flex flex-col gap-2">
                            @forelse ($rows as $record)
                                <div wire:key="record-{{ $record->id }}" class="flex items-start justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                    <div class="min-w-0 flex-1 space-y-1">
                                        <div class="font-medium text-zinc-800 dark:text-white">
                                            {{ $record->title ?: 'Rekod' }}
                                            @if ($record->session)
                                                <span class="font-normal text-zinc-500">· Sesi {{ $record->session }}</span>
                                            @endif
                                        </div>

                                        @if ($summary = $this->summary($component, $record))
                                            <flux:text size="sm">{{ $summary }}</flux:text>
                                        @endif

                                        @if ($record->evidence)
                                            <flux:text size="sm" class="break-words">Bukti: {{ Str::limit($record->evidence, 160) }}</flux:text>
                                        @endif

                                        @foreach ($record->attachments as $attachment)
                                            <div wire:key="attachment-{{ $attachment->id }}">
                                                <flux:link :href="route('attachments.download', $attachment)" class="text-sm">
                                                    <flux:icon.paper-clip variant="micro" class="inline" /> {{ $attachment->original_name }}
                                                </flux:link>
                                            </div>
                                        @endforeach

                                        @if (blank($record->evidence) && $record->attachments->isEmpty())
                                            <flux:badge size="sm" :color="$component->criteria ? 'zinc' : 'red'">Tiada bukti</flux:badge>
                                        @endif
                                    </div>

                                    @if ($this->canEdit)
                                        <div class="flex shrink-0 gap-1">
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openRecord({{ $component->id }}, {{ $record->id }})">
                                                {{ $component->criteria ? 'Isi bukti' : '' }}
                                            </flux:button>
                                            @unless ($component->criteria)
                                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteRecord({{ $record->id }})" wire:confirm="Padam rekod ini berserta lampirannya?" />
                                            @endunless
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="flex flex-col items-center gap-2 rounded-lg border border-dashed border-zinc-300 px-4 py-8 text-center dark:border-white/15">
                                    <flux:icon.document-plus class="text-zinc-400" />
                                    <flux:text>Belum ada rekod untuk komponen ini.</flux:text>
                                    @if ($this->canEdit)
                                        <flux:button size="sm" icon="plus" wire:click="openRecord({{ $component->id }})">Tambah rekod pertama</flux:button>
                                    @endif
                                </div>
                            @endforelse
                        </div>
                    @endif
                </flux:card>
            @endif

            {{-- Previous / next --}}
            @if (count($this->sections) > 1)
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

                    <flux:text size="sm" class="hidden text-center md:block">Rekod disimpan sebaik sahaja anda klik Simpan.</flux:text>

                    <flux:spacer />

                    @if ($nextKey)
                        <flux:button variant="primary" icon:trailing="arrow-right" wire:click="step(1)" class="max-w-[45%]">
                            <span class="truncate">{{ $nextKey === 'hantar' ? 'Semakan & hantar' : 'Seterusnya' }}</span>
                        </flux:button>
                    @endif
                </flux:card>
            @endif
        </main>
    </div>

    {{-- Record pop-up --}}
    <flux:modal name="record-form" class="w-full md:w-[38rem]">
        @if ($this->activeComponent)
            <form wire:submit="saveRecord" class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ $this->activeComponent->code }} · {{ $this->activeComponent->title }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ $this->activeComponent->criteria ? 'Kriteria: '.$this->editingRecord?->title : ($this->editingRecord ? 'Kemas kini rekod' : 'Rekod baharu') }}
                    </flux:text>
                </div>

                @foreach ($this->fields as $field)
                    <div wire:key="field-{{ $field['key'] }}">
                        @switch($field['kind'])
                            @case('select')
                                <flux:select wire:model="form.{{ $field['key'] }}" :label="$field['label']" placeholder="Pilih...">
                                    @foreach ($field['options'] as $option)
                                        <flux:select.option value="{{ $option }}">{{ $field['labels'][$option] ?? $option }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                @break

                            @case('score')
                                <flux:select wire:model="form.{{ $field['key'] }}" :label="$field['label'].' (1–5)'" placeholder="Pilih skor...">
                                    @foreach ([1, 2, 3, 4, 5] as $score)
                                        <flux:select.option value="{{ $score }}">{{ $score }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                @break

                            @case('textarea')
                                <flux:textarea wire:model="form.{{ $field['key'] }}" :label="$field['label']" rows="3" />
                                @break

                            @case('number')
                                <flux:input wire:model="form.{{ $field['key'] }}" :label="$field['label']" type="number" step="any" min="0" />
                                @break

                            @default
                                @if (! empty($field['suggestions']))
                                    {{--
                                        Type-to-search list built with Alpine (ships with Livewire), styled like Flux's
                                        dropdowns and as wide as the input. Any text is still allowed.
                                        Matches every word typed, in any order: "prog obj" finds OBJECT ORIENTED PROGRAMMING.
                                    --}}
                                    <div
                                        class="relative"
                                        x-data="{
                                            value: $wire.entangle('form.{{ $field['key'] }}'),
                                            items: @js($field['suggestions']),
                                            open: false,
                                            active: -1,
                                            get matches() {
                                                const words = (this.value ?? '').toLowerCase().split(/\s+/).filter(Boolean);
                                                const found = this.items.filter(item => words.every(w => item.toLowerCase().includes(w)));
                                                return (found.length === 1 && found[0] === this.value) ? [] : found.slice(0, 50);
                                            },
                                            pick(item) { this.value = item; this.open = false; this.active = -1; },
                                            move(step) {
                                                if (! this.open) { this.open = true; return; }
                                                const n = this.matches.length;
                                                if (n) { this.active = (this.active + step + n) % n; this.$refs.list.children[this.active]?.scrollIntoView({ block: 'nearest' }); }
                                            },
                                        }"
                                        x-on:click.outside="open = false"
                                        x-on:keydown.escape="if (open) { open = false; $event.stopPropagation(); }"
                                    >
                                        <flux:input
                                            name="form.{{ $field['key'] }}"
                                            x-model="value"
                                            x-on:focus="open = true"
                                            x-on:input="open = true; active = -1"
                                            x-on:keydown.arrow-down.prevent="move(1)"
                                            x-on:keydown.arrow-up.prevent="move(-1)"
                                            x-on:keydown.enter="if (open && active >= 0 && matches[active]) { $event.preventDefault(); pick(matches[active]); }"
                                            :label="$field['label']"
                                            description="Taip kod atau nama kursus untuk cari dalam senarai."
                                            icon="magnifying-glass"
                                            autocomplete="off"
                                        />

                                        <div
                                            x-show="open && matches.length"
                                            x-transition.opacity.duration.100ms
                                            style="display: none"
                                            class="absolute inset-x-0 top-full z-50 mt-1 max-h-64 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-600 dark:bg-zinc-700"
                                            role="listbox"
                                            x-ref="list"
                                        >
                                            <template x-for="(item, index) in matches" :key="item">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    x-on:mousedown.prevent="pick(item)"
                                                    x-on:mouseenter="active = index"
                                                    :aria-selected="index === active"
                                                    :class="index === active ? 'bg-zinc-100 dark:bg-zinc-600' : ''"
                                                    class="block w-full truncate rounded-md px-2 py-1.5 text-start text-sm text-zinc-800 dark:text-white"
                                                    x-text="item"
                                                ></button>
                                            </template>
                                        </div>
                                    </div>
                                @else
                                    <flux:input wire:model="form.{{ $field['key'] }}" :label="$field['label']" />
                                @endif
                        @endswitch
                    </div>
                @endforeach

                <flux:textarea
                    wire:model="evidence"
                    label="Bukti (huraian atau pautan)"
                    description="Contoh: pautan Google Drive, no. rujukan surat lantikan, URL penerbitan."
                    rows="3"
                />

                <div class="flex flex-col gap-2">
                    <flux:input type="file" wire:model="upload" label="Lampiran (pilihan)" description="PDF, imej, Word, Excel atau PowerPoint. Maksimum 8 MB." />
                    <div wire:loading wire:target="upload"><flux:text size="sm">Memuat naik...</flux:text></div>

                    @foreach ($this->editingRecord?->attachments ?? [] as $attachment)
                        <div wire:key="modal-attachment-{{ $attachment->id }}" class="flex items-center justify-between gap-2 text-sm">
                            <flux:link :href="route('attachments.download', $attachment)">{{ $attachment->original_name }}</flux:link>
                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="deleteAttachment({{ $attachment->id }})" wire:confirm="Padam lampiran ini?" />
                        </div>
                    @endforeach
                </div>

                <div class="flex gap-2">
                    <flux:spacer />
                    <flux:modal.close>
                        <flux:button variant="ghost">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="upload,saveRecord">Simpan</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
