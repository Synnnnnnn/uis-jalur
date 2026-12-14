<x-filament-panels::page>
    <div
        x-data="{
            users: Array.from({ length: 300 }, (_, index) => index % 4),
            timer: null,
            tick: 0,
            labels: ['PYD mengisi LNPT', 'PP1 menilai', 'PP2 menilai', 'Semak keputusan'],
            init() {
                this.start();
            },
            start() {
                if (this.timer !== null) return;

                this.timer = setInterval(() => {
                    const start = (this.tick * 17) % this.users.length;

                    for (let offset = 0; offset < 13; offset++) {
                        const index = (start + offset) % this.users.length;
                        this.users[index] = (this.users[index] + 1) % this.labels.length;
                    }

                    this.tick++;
                }, 1800);
            },
            pause() {
                clearInterval(this.timer);
                this.timer = null;
            },
            destroy() {
                this.pause();
            },
            total(stage) {
                return this.users.filter(value => value === stage).length;
            },
        }"
        class="uis-demo"
    >
        <x-filament::section>
            <x-slot name="heading">
                300 pengguna simulasi aktif
            </x-slot>
            <x-slot name="description">
                Pengguna maya bergerak antara pengisian, penilaian dan semakan keputusan. Angka ini ialah hasil simulasi.
            </x-slot>

            <div class="uis-demo-stages">
                <template x-for="(label, stage) in labels" :key="stage">
                    <div class="uis-demo-stage">
                        <span x-text="label"></span>
                        <strong x-text="total(stage)"></strong>
                    </div>
                </template>
            </div>

            <div class="uis-demo-control">
                <x-filament::button
                    type="button"
                    color="gray"
                    x-on:click="timer === null ? start() : pause()"
                    x-text="timer === null ? 'Sambung simulasi' : 'Jeda simulasi'"
                >
                    Jeda simulasi
                </x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
