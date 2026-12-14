<?php

namespace App\Models;

use App\Enums\CycleStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One round of LNPT (kitaran penilaian), e.g. "LNPT 2026". Uses exactly one scheme.
 */
#[Fillable([
    'title', 'scheme', 'period_start', 'period_end', 'status',
    'pyd_opens_at', 'pyd_closes_at', 'pp1_opens_at', 'pp1_closes_at', 'pp2_opens_at', 'pp2_closes_at',
    'settings',
])]
class Cycle extends Model
{
    /**
     * Per-cycle settings, used when a cycle's own settings don't override them. Same keys and
     * defaults as the Python prototype (defaults() in LNPT_UIS/app.py).
     */
    /** The TERAS + JALUR instrument starts in 2026: no cycle or PYD/PP1/PP2 date may be earlier. */
    public const EARLIEST_DATE = '2026-01-01';

    public const DEFAULT_SETTINGS = [
        // Final mark = PP1 x pp1_weight% + PP2 x (100 - pp1_weight)%, per component.
        'pp1_weight' => 50,
        // Publishing needs the admin to confirm the weighting and the scoring policies below.
        'combine_confirmed' => false,
        'rules_confirmed' => false,
        'bonus_enabled' => false,
        'min_policy' => 'warn',      // warn | factor  (below JALUR minimum activities)
        'index_policy' => 'count',   // count | category  (J2-B2 indexing)
        'impact_policy' => 'absolute',
    ];

    protected function casts(): array
    {
        return [
            'status' => CycleStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'pyd_opens_at' => 'datetime',
            'pyd_closes_at' => 'datetime',
            'pp1_opens_at' => 'datetime',
            'pp1_closes_at' => 'datetime',
            'pp2_opens_at' => 'datetime',
            'pp2_closes_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<Component, $this> */
    public function components(): HasMany
    {
        return $this->hasMany(Component::class, 'scheme', 'scheme');
    }

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::DEFAULT_SETTINGS[$key] ?? null;
    }

    /** PP1's share of the final mark, 0..1 (PP2 gets the rest). */
    public function pp1Weight(): float
    {
        return max(0.0, min(100.0, (float) $this->setting('pp1_weight'))) / 100;
    }

    /**
     * Is the window for this stage open right now? Stage is 'pyd', 'pp1' or 'pp2'.
     * Open = the cycle is Dibuka, the stage's switch is on, and now is inside its dates.
     * An empty open/close date means "no limit on that side". Windows are independent: they
     * may overlap. Within one evaluation, PP2 still waits for PP1 to submit.
     */
    /**
     * Why a stage cannot act right now, in words for the lock notice; null when it is open.
     * Dates are shown in the app's time zone (Malaysia).
     */
    public function windowNotice(string $stage): ?string
    {
        if ($this->windowIsOpen($stage)) {
            return null;
        }

        $name = strtoupper($stage);
        $opens = $this->opensOn($stage);
        $period = sprintf(
            'Tempoh %s: %s hingga %s.',
            $name,
            $opens?->format('d/m/Y') ?? 'tiada had',
            $this->closesOn($stage)?->format('d/m/Y') ?? 'tiada had',
        );

        if ($this->status !== CycleStatus::Open) {
            return "Kitaran ini berstatus {$this->status->label()}. {$period}";
        }

        if ($opens !== null && now()->lt($opens)) {
            return "Belum dibuka. {$period}";
        }

        return "Tempoh telah tamat. {$period}";
    }

    public function windowIsOpen(string $stage): bool
    {
        // Each stage acts only while the cycle is Dibuka and now is inside the stage's own dates.
        // (The prototype also had a per-stage on/off switch; UIS uses the dates alone.)
        if ($this->status !== CycleStatus::Open) {
            return false;
        }

        $opens = $this->opensOn($stage);
        $closes = $this->closesOn($stage);

        return ($opens === null || now()->gte($opens)) && ($closes === null || now()->lte($closes));
    }

    /**
     * Stage periods are whole days (Malaysia time): a stage opens at the start of its opening
     * day and closes at the end of its closing day, whatever time is stored.
     */
    public function opensOn(string $stage): ?CarbonInterface
    {
        return $this->{"{$stage}_opens_at"}?->copy()->startOfDay();
    }

    public function closesOn(string $stage): ?CarbonInterface
    {
        return $this->{"{$stage}_closes_at"}?->copy()->endOfDay();
    }
}
