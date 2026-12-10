@php
    $pyd = $evaluation->pyd;
    $cycle = $evaluation->cycle;
    $mark = fn ($value) => number_format((float) $value, 2);
@endphp
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Slip keputusan LNPT · {{ $pyd->name }} · {{ $cycle->title }}</title>
    <style>
        /* Self-contained so the printout looks the same whatever the app's theme. A4 portrait. */
        @page { size: A4; margin: 15mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f4f5; color: #18181b; font: 10.5pt/1.45 "Segoe UI", Arial, sans-serif; }
        .sheet { max-width: 210mm; margin: 24px auto; background: #fff; padding: 18mm 16mm; box-shadow: 0 1px 4px rgb(0 0 0 / .12); }
        .toolbar { max-width: 210mm; margin: 24px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar a, .toolbar button { font: inherit; padding: 7px 14px; border-radius: 8px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #047857; border-color: #047857; color: #fff; font-weight: 600; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #047857; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 15pt; margin: 0; }
        .muted { color: #71717a; }
        .small { font-size: 9pt; }
        .info { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 24px; margin-bottom: 14px; }
        .info div { display: flex; gap: 6px; }
        .info dt { color: #71717a; min-width: 30mm; }
        .info dd { margin: 0; font-weight: 600; }
        .totals { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 4px 0 16px; }
        .totals div { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
        .totals strong { display: block; font-size: 14pt; font-variant-numeric: tabular-nums; }
        .totals .final { background: #ecfdf5; border-color: #6ee7b7; }
        .totals .final strong { color: #047857; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; page-break-inside: auto; }
        tr { page-break-inside: avoid; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #e4e4e7; text-align: left; vertical-align: top; }
        th.num, td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; width: 22mm; }
        td.code { width: 16mm; font-weight: 600; white-space: nowrap; }
        thead th { background: #f4f4f5; font-size: 9pt; color: #52525b; }
        .section th { background: #ecfdf5; color: #065f46; font-size: 9.5pt; }
        .subtotal td { font-weight: 600; background: #fafafa; }
        .grand td { font-weight: 700; font-size: 11pt; border-top: 2px solid #047857; border-bottom: none; }
        footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #e4e4e7; }
        @media print {
            body { background: #fff; }
            .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ url()->previous() }}">Kembali</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <main class="sheet">
        <header>
            <div>
                <div class="small muted">Universiti Islam Selangor · e-LNPT</div>
                <h1>Slip Keputusan Laporan Nilaian Prestasi Tahunan</h1>
                <div class="muted">{{ $cycle->title }} · tempoh pencapaian {{ $cycle->period_start?->format('d/m/Y') }} – {{ $cycle->period_end?->format('d/m/Y') }}</div>
            </div>
            <div class="small muted" style="text-align: right">
                Diterbitkan<br><strong style="color: #18181b">{{ $evaluation->published_at?->format('d/m/Y') }}</strong>
            </div>
        </header>

        <dl class="info">
            <div><dt>Nama</dt><dd>{{ $pyd->name }}</dd></div>
            <div><dt>No. staf</dt><dd>{{ $pyd->staff_no }}</dd></div>
            <div><dt>Jawatan</dt><dd>{{ $evaluation->position ?? '—' }}</dd></div>
            <div><dt>Gred</dt><dd>{{ $evaluation->grade?->value ?? '—' }}</dd></div>
            <div><dt>Fakulti</dt><dd>{{ $pyd->faculty?->name ?? '—' }}</dd></div>
            <div><dt>Jabatan</dt><dd>{{ $pyd->department?->name ?? '—' }}</dd></div>
            <div><dt>Jalur</dt><dd>{{ $evaluation->jalur ? $evaluation->jalur->value.' · '.$evaluation->jalur->label() : '—' }}</dd></div>
            <div><dt>PP1 / PP2</dt><dd>{{ $evaluation->pp1?->name ?? '—' }} / {{ $evaluation->pp2?->name ?? '—' }}</dd></div>
        </dl>

        <div class="totals">
            <div><span class="small muted">TERAS</span><strong>{{ $mark($result->teras) }} <span class="small muted">/ 60</span></strong></div>
            <div><span class="small muted">JALUR</span><strong>{{ $mark($result->jalur) }} <span class="small muted">/ 40</span></strong></div>
            <div><span class="small muted">Bonus</span><strong>{{ $mark($result->bonus) }}</strong></div>
            <div class="final"><span class="small muted">Markah akhir</span><strong>{{ $mark($result->total) }}</strong></div>
        </div>

        <table>
            <thead>
                <tr><th>Kod</th><th>Komponen</th><th class="num">Wajaran</th><th class="num">Markah</th></tr>
            </thead>
            <tbody>
                @foreach ($sections as $section)
                    <tr class="section"><th colspan="4">{{ $section['title'] }}</th></tr>
                    @foreach ($section['rows'] as $row)
                        <tr>
                            <td class="code">{{ $row['code'] }}</td>
                            <td>{{ $row['title'] }}</td>
                            <td class="num">{{ $mark($row['max']) }}</td>
                            <td class="num">{{ $mark($row['mark']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="subtotal">
                        <td></td><td>Jumlah {{ $section['code'] }}</td>
                        <td class="num">{{ $mark($section['rows']->sum('max')) }}</td>
                        <td class="num">{{ $mark($section['rows']->sum('mark')) }}</td>
                    </tr>
                @endforeach

                @if ($bonusRows->isNotEmpty())
                    <tr class="section"><th colspan="4">BONUS · diluluskan oleh HR</th></tr>
                    @foreach ($bonusRows as $row)
                        <tr>
                            <td class="code">{{ $row['code'] }}</td>
                            <td>{{ $row['title'] }}</td>
                            <td class="num">{{ $mark($row['max']) }}</td>
                            <td class="num">{{ $mark($row['mark']) }}</td>
                        </tr>
                    @endforeach
                @endif

                <tr class="grand">
                    <td></td><td>Markah akhir (TERAS + JALUR + bonus)</td>
                    <td class="num"></td>
                    <td class="num">{{ $mark($result->total) }}</td>
                </tr>
            </tbody>
        </table>

        <p class="small muted">
            Markah setiap komponen ialah gabungan penilaian PP1 dan PP2
            ({{ round(($result->breakdown['pp1_weight'] ?? 0.5) * 100) }}% PP1, {{ 100 - round(($result->breakdown['pp1_weight'] ?? 0.5) * 100) }}% PP2),
            dan dibekukan semasa keputusan diterbitkan.
            Markah akhir dihadkan kepada {{ (int) ($result->breakdown['final_mark_cap'] ?? 100) }}@if (($result->breakdown['uncapped_total'] ?? 0) > (float) $result->total)
                (jumlah sebelum had: {{ $mark($result->breakdown['uncapped_total']) }})@endif.
        </p>

        <footer class="small muted">
            Dokumen ini dijana oleh sistem e-LNPT UIS pada {{ now()->format('d/m/Y H:i') }} dan tidak memerlukan tandatangan.
        </footer>
    </main>
</body>
</html>
