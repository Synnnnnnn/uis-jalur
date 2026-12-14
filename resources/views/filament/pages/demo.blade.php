<x-filament-panels::page>
    @php
        $traffic = app(\App\Support\SimulatedTraffic::class);
        $activity = $traffic->activity();
        $log = $traffic->log($this->logOffset);
        $totals = app(\App\Support\DemoDataset::class)->totals();
    @endphp

    <x-filament::section heading="Sumber data">
        <x-slot name="description">
            {{ $totals === [] ? 'Pangkalan data sebenar sedang digunakan.' : 'Mod demo: seluruh sistem menggunakan pangkalan data rekaan. Perubahan tidak menyentuh data sebenar.' }}
        </x-slot>

        {{ $this->toggleDemoDataAction }}
        {{ $this->generateDemoDataAction }}
        {{ $this->toggleCursorsAction }}

        @if ($totals !== [])
            <div class="uis-demo-stages uis-demo-control">
                @foreach ([
                    'Fakulti' => \App\Filament\Resources\Faculties\FacultyResource::class,
                    'Jabatan' => \App\Filament\Resources\Departments\DepartmentResource::class,
                    'Kakitangan' => \App\Filament\Resources\Staff\StaffResource::class,
                    'Kursus' => \App\Filament\Resources\Courses\CourseResource::class,
                    'Sesi Akademik' => \App\Filament\Resources\AcademicSessions\AcademicSessionResource::class,
                ] as $label => $resource)
                    <a class="uis-demo-stage" href="{{ $resource::getUrl() }}">
                        <span>{{ $label }}</span>
                        <strong>{{ $totals[$label] }}</strong>
                    </a>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    <div @if ($this->logOffset === 0 && $activity['active'] > 0) wire:poll.5s @endif>
        <x-filament::section heading="Data dan aktiviti simulasi">
            <div class="uis-demo-stages">
                <div class="uis-demo-stage">
                    <span>Profil demo berdaftar</span>
                    <strong>{{ \App\Support\SimulatedTraffic::PROFILES }}</strong>
                </div>
                <div class="uis-demo-stage">
                    <span>Pengguna demo aktif</span>
                    <strong>{{ $activity['active'] }}</strong>
                </div>
            </div>

            <p class="uis-demo-control">
                Kursor rekaan dipaparkan pada halaman pengguna yang sedang anda lihat. Buka halaman log masuk dalam tetingkap berasingan untuk melihatnya.
            </p>

            <div class="uis-sim-log">
                @if ($log['events'] !== [])
                    <table>
                        <caption>Log aktiviti demo</caption>
                        <thead>
                            <tr><th scope="col">Masa</th><th scope="col">Nama</th><th scope="col">Halaman</th><th scope="col">Tindakan</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($log['events'] as $event)
                                <tr>
                                    <td>{{ date('H:i:s', $event['time']) }}</td>
                                    <td>{{ $event['name'] }}</td>
                                    <td>{{ $event['page'] }}</td>
                                    <td>{{ $event['action'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p>Aktifkan data demo untuk memulakan log.</p>
                @endif
            </div>

            @if ($log['older'] || $this->logOffset > 0)
                <div class="uis-demo-control">
                    <x-filament::button color="gray" wire:click="viewLatest" :disabled="$this->logOffset === 0">Terkini</x-filament::button>
                    <x-filament::button color="gray" wire:click="viewOlder" :disabled="! $log['older']">Aktiviti terdahulu</x-filament::button>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
