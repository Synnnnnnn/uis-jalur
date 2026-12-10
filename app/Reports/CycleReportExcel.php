<?php

namespace App\Reports;

use App\Models\User;
use Carbon\CarbonInterface;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes a CycleReport to an Excel file with two sheets: "Ringkasan" (summary figures) and
 * "Senarai PYD" (one row per LNPT). Uses OpenSpout, which Filament already installs.
 * Text is written as text cells, so a name starting with "=" is never run as a formula.
 */
final class CycleReportExcel
{
    public static function write(CycleReport $report, string $path, ?User $by = null): void
    {
        $bold = (new Style())->setFontBold();
        $title = (new Style())->setFontBold()->setFontSize(14);
        $header = (new Style())->setFontBold()->setBackgroundColor('D1FAE5')->setShouldWrapText();
        $number = (new Style())->setFormat('0.00');

        $writer = new Writer();
        $writer->setCreator('e-LNPT UIS');
        $writer->openToFile($path);

        // ---------------------------------------------------------------- Ringkasan
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Ringkasan');
        $sheet->setColumnWidth(34, 1);
        $sheet->setColumnWidth(14, 2, 3);

        $cycle = $report->cycle;
        $writer->addRow(Row::fromValues(["Laporan LNPT — {$cycle->title}"], $title));
        $writer->addRow(Row::fromValues(['Tempoh pencapaian', self::date($cycle->period_start).' – '.self::date($cycle->period_end)]));
        $writer->addRow(Row::fromValues(['Dijana pada', now()->format('d/m/Y H:i')]));
        if ($by) {
            $writer->addRow(Row::fromValues(['Dijana oleh', $by->name]));
        }
        $writer->addRow(Row::fromValues(['Penapis', $report->filters === [] ? 'Tiada (semua PYD dalam kitaran)' : collect($report->filters)->map(fn ($v, $k) => "{$k}: {$v}")->implode('; ')]));
        $writer->addRow(Row::fromValues(['Nota', 'Purata, taburan dan pecahan di bawah dikira daripada markah yang telah diterbitkan sahaja.']));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['Status LNPT', 'Bilangan'], $header));
        foreach ($report->statusCounts() as $label => $count) {
            $writer->addRow(Row::fromValues([$label, $count]));
        }
        $writer->addRow(Row::fromValues(['Jumlah', $report->rows->count()], $bold));
        $writer->addRow(Row::fromValues([]));

        $stats = $report->publishedStats();
        $writer->addRow(Row::fromValues(['Markah akhir (diterbitkan)', 'Nilai'], $header));
        $writer->addRow(Row::fromValues(['Bilangan diterbitkan', $stats['count']]));
        foreach (['average' => 'Purata', 'median' => 'Median', 'highest' => 'Tertinggi', 'lowest' => 'Terendah'] as $key => $label) {
            $writer->addRow(Row::fromValuesWithStyles([$label, $stats[$key]], null, [1 => $number]));
        }
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValues(['Taburan markah akhir', 'Bilangan'], $header));
        foreach ($report->bands() as $label => $count) {
            $writer->addRow(Row::fromValues([$label, $count]));
        }
        $writer->addRow(Row::fromValues([]));

        foreach (['jalur_code' => 'Mengikut jalur', 'department' => 'Mengikut jabatan', 'grade' => 'Mengikut gred'] as $key => $heading) {
            $writer->addRow(Row::fromValues([$heading, 'Bilangan', 'Purata'], $header));
            foreach ($report->averagesBy($key) as $label => $group) {
                $writer->addRow(Row::fromValuesWithStyles([(string) $label, $group['count'], $group['average']], null, [2 => $number]));
            }
            $writer->addRow(Row::fromValues([]));
        }

        // ---------------------------------------------------------------- Senarai PYD
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Senarai PYD');

        $columns = [
            ['No. staf', 12], ['Nama', 36], ['Fakulti', 28], ['Jabatan', 28], ['Jawatan', 18], ['Gred', 8], ['Jalur', 7],
            ['Status', 20], ['PP1', 30], ['PP2', 30],
            ['PYD hantar', 12], ['PP1 hantar', 12], ['PP2 hantar', 12], ['Diterbitkan', 12],
            ...array_map(fn ($g) => ["TERAS {$g}", 10], CycleReport::TERAS_GROUPS),
            ['TERAS /60', 10], ['JALUR /40', 10], ['Bonus', 9], ['Markah akhir', 12], ['Sumber markah', 26],
        ];
        foreach ($columns as $index => [, $width]) {
            $sheet->setColumnWidth($width, $index + 1);
        }
        $writer->addRow(Row::fromValues(array_column($columns, 0), $header));

        $firstNumber = 14; // zero-based index of "TERAS I"
        $numberStyles = array_fill_keys(range($firstNumber, $firstNumber + 8), $number);

        foreach ($report->rows as $row) {
            $groups = array_map(fn ($g) => isset($row['groups'][$g]) ? round($row['groups'][$g], 2) : null, CycleReport::TERAS_GROUPS);

            $writer->addRow(Row::fromValuesWithStyles([
                (string) $row['staff_no'], $row['name'], $row['faculty'], $row['department'], $row['position'], $row['grade'], $row['jalur_code'],
                $row['status']->label(), $row['pp1'], $row['pp2'],
                self::date($row['submitted_at']), self::date($row['pp1_submitted_at']), self::date($row['pp2_submitted_at']), self::date($row['published_at']),
                ...$groups,
                self::mark($row['teras']), self::mark($row['jalur']), self::mark($row['bonus']), self::mark($row['total']), $row['source'],
            ], null, $numberStyles));
        }

        $writer->close();
    }

    private static function date(?CarbonInterface $date): ?string
    {
        return $date?->format('d/m/Y');
    }

    private static function mark(?float $mark): ?float
    {
        return $mark === null ? null : round($mark, 2);
    }
}
