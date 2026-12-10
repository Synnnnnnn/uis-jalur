<?php

namespace App\Filament\Resources\Evaluations\Widgets;

use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Models\Cycle;
use App\Models\EvaluationResult;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Score stats above the Penilaian list, for the cycle HR is most likely working on
 * (the newest open one, else the newest). Averages use published (frozen) marks only.
 */
class EvaluationStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    // Render with the page (a few count queries), not after it loads.
    protected static bool $isLazy = false;

    public static function cycle(): ?Cycle
    {
        return Cycle::query()->where('status', CycleStatus::Open)->latest('period_start')->first()
            ?? Cycle::query()->latest('period_start')->first();
    }

    protected function getHeading(): ?string
    {
        return ($cycle = self::cycle()) ? "Statistik {$cycle->title}" : null;
    }

    protected function getStats(): array
    {
        $cycle = self::cycle();

        if (! $cycle) {
            return [Stat::make('Kitaran', 'Tiada')];
        }

        $byStatus = $cycle->evaluations()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (EvaluationStatus ...$statuses) => (int) collect($statuses)->sum(fn ($s) => $byStatus[$s->value] ?? 0);
        $all = (int) $byStatus->sum();

        $totals = EvaluationResult::query()
            ->whereHas('evaluation', fn ($q) => $q->whereBelongsTo($cycle)->where('status', EvaluationStatus::Published))
            ->pluck('total')
            ->map(fn ($t) => (float) $t);

        return [
            Stat::make('PYD dalam kitaran', $all)
                ->description($count(EvaluationStatus::Draft).' masih draf'),
            Stat::make('Sedang dinilai', $count(EvaluationStatus::Submitted, EvaluationStatus::Pp1Done))
                ->description($count(EvaluationStatus::Submitted).' menunggu PP1 · '.$count(EvaluationStatus::Pp1Done).' menunggu PP2'),
            Stat::make('Menunggu penerbitan', $count(EvaluationStatus::Pp2Done))
                ->description('PP1 dan PP2 telah selesai')
                ->color($count(EvaluationStatus::Pp2Done) > 0 ? 'warning' : 'gray'),
            Stat::make('Diterbitkan', $totals->count())
                ->description($totals->isEmpty() ? 'Belum ada keputusan' : 'Purata '.number_format($totals->avg(), 2).' · tertinggi '.number_format($totals->max(), 2).' · terendah '.number_format($totals->min(), 2))
                ->color('success'),
        ];
    }
}
