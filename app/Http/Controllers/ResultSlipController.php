<?php

namespace App\Http\Controllers;

use App\Enums\Jalur;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\Evaluation;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * "Slip keputusan LNPT": the PYD's own published result as a printable page (the browser's
 * print dialog saves it as PDF). Shows the combined final marks per component only, never
 * PP1's and PP2's separate marks. Built from the frozen result, so it never changes after
 * publication. Open to the PYD themselves and to HR / admin.
 */
class ResultSlipController extends Controller
{
    public function __invoke(Evaluation $evaluation): View
    {
        Gate::authorize('view-result-slip', $evaluation);

        $evaluation->load('cycle', 'pyd.faculty', 'pyd.department', 'pp1', 'pp2', 'result', 'publisher');
        $result = $evaluation->result;

        $components = Component::query()->where('scheme', $evaluation->cycle->scheme)->orderBy('sort_order')->get();
        $items = collect($result->breakdown['final']['items'] ?? []);
        $approvedBonus = collect($result->breakdown['bonus'] ?? []);   // component id => amount

        // Sections in rubric order: TERAS I..V, the jalur, then bonus (only if any was approved).
        $sections = $components
            ->filter(fn (Component $c) => $items->has($c->code))
            ->groupBy('group_code')
            ->map(fn ($group, $code) => [
                'code' => $code,
                'title' => self::sectionTitle($code),
                'rows' => $group->map(fn (Component $c) => [
                    'code' => $c->code,
                    'title' => $c->title,
                    'max' => (float) ($items[$c->code]['max'] ?? $c->weightFor($evaluation->grade)),
                    'mark' => (float) $items[$c->code]['mark'],
                ])->values(),
            ])
            ->values();

        $bonusRows = $components
            ->filter(fn (Component $c) => $approvedBonus->has((string) $c->id) || $approvedBonus->has($c->id))
            ->map(fn (Component $c) => [
                'code' => $c->code,
                'title' => $c->title,
                'max' => $c->weightFor($evaluation->grade),
                'mark' => (float) ($approvedBonus[(string) $c->id] ?? $approvedBonus[$c->id]),
            ])
            ->values();

        AuditLog::record('evaluation.slip_viewed', $evaluation);

        return view('lnpt.slip', [
            'evaluation' => $evaluation,
            'result' => $result,
            'sections' => $sections,
            'bonusRows' => $bonusRows,
        ]);
    }

    private static function sectionTitle(string $group): string
    {
        $jalur = Jalur::tryFrom($group);

        return $jalur
            ? "JALUR {$jalur->value} · {$jalur->label()}"
            : "TERAS {$group} · ".config("lnpt.groups.{$group}");
    }
}
