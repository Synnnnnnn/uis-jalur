<x-filament-panels::page>
    <x-filament::section heading="Ujian kestabilan markah">
        <p>1,000 bot · 50 bagi setiap gabungan gred dan jalur · Rubrik 2026 tanpa bonus</p>
        <p>Setiap bot menghantar rekod rekaan dalam memori. Semua template menggunakan rekod yang sama sebelum dan selepas satu rekod rawak ditolak. Tiada perubahan kepada LNPT atau pemberat rasmi.</p>
        <div style="margin-top:1rem">
            <x-filament::button wire:click="simulate" wire:loading.attr="disabled">
                {{ $report ? 'Uji sampel baharu' : 'Jalankan simulasi bot' }}
            </x-filament::button>
        </div>
    </x-filament::section>
    @if ($report)
        @php
            $results = $report['results'];
            $choice = $results[$selected] ?? $results['T01'];
        @endphp
        <x-filament::section heading="Perbandingan 20 template">
            <p>Sampel {{ $seed }} · {{ number_format($report['records']) }} rekod aktiviti · {{ number_format($report['components']) }} komponen dinilai</p>
            <p>Disusun mengikut P95 terendah. Bagi 95% bot, perubahan mutlak markah tidak melebihi nilai P95. Jika seri, purata perubahan lebih kecil didahulukan.</p>
            <p>T01 ialah asas 60/40. Campuran 0% mengekalkan nisbah asal komponen dalam setiap bahagian. Pada 100%, semua komponen dalam bahagian itu menerima pemberat sama.</p>
            <p>Δ ialah perubahan mutlak selepas penolakan. Beza asas ialah purata beza mutlak daripada T01 sebelum penolakan. SP ialah sisihan piawai markah awal.</p>
            <div style="overflow-x:auto;margin-top:1rem">
                <table style="width:100%;text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums">
                    <thead><tr>
                        @foreach (['Pilih','TERAS / JALUR','Campuran','Purata','SP','Purata Δ','P95 Δ','Maks Δ','Beza asas'] as $label)
                            <th style="padding:.5rem;text-align:right">{{ $label }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($results as $id => $row)
                            <tr wire:key="template-{{ $id }}" style="{{ $selected === $id ? 'background:rgba(20,184,166,.15);font-weight:700' : '' }}">
                                <td style="padding:.45rem"><label><input type="radio" wire:model.live="selected" value="{{ $id }}"> {{ $id }}</label></td>
                                <td>{{ $row['teras'] }} / {{ 100 - $row['teras'] }}</td>
                                <td>{{ $row['blend'] }}%</td>
                                @foreach (['mean','sd','delta','p95','max','drift'] as $metric)
                                    <td style="padding:.45rem">{{ number_format($row[$metric], 3) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
        <x-filament::section heading="Pilihan simulasi · {{ $selected }}">
            <p>Purata perubahan mutlak mengikut gred dan jalur, daripada kumpulan paling sensitif. Pilihan ini hanya untuk analisis sesi ini.</p>
            <div class="uis-demo-stages">
                @foreach ($choice['groups'] as $group => $change)
                    <div class="uis-demo-stage"><span>{{ $group }}</span><strong>{{ number_format($change, 3) }}</strong></div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
