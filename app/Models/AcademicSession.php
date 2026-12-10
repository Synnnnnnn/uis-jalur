<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An academic session (semester) copied from SP3, e.g. 261 = 2026/2027 Semester 1.
 */
#[Fillable(['code', 'academic_year', 'term', 'programme_type', 'start_date', 'end_date'])]
class AcademicSession extends Model
{
    protected function casts(): array
    {
        return [
            'term' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * Sessions that overlap a cycle's period, one entry per code, for the "Sesi" dropdown:
     * ['261' => '261 · 2026/2027 Semester 1', ...], oldest first.
     * Empty when none are loaded, so the form falls back to the rubric's I / II / III.
     *
     * @return array<string, string>
     */
    public static function optionsFor(Cycle $cycle): array
    {
        if ($cycle->period_start === null || $cycle->period_end === null) {
            return [];
        }

        $options = [];

        static::query()
            ->whereDate('start_date', '<=', $cycle->period_end)
            ->whereDate('end_date', '>=', $cycle->period_start)
            ->orderBy('start_date')
            ->orderBy('code')
            ->get()
            ->each(function (AcademicSession $session) use (&$options) {
                $options[$session->code] ??= $session->label();
            });

        return $options;
    }

    public function label(): string
    {
        return trim(implode(' · ', array_filter([
            $this->code,
            trim(($this->academic_year ?? '').($this->term ? ' Semester '.$this->term : '')),
        ])));
    }
}
