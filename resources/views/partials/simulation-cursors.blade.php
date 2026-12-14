@if (app()->isLocal() && app(\App\Support\SimulatedTraffic::class)->showsCursors(request()->route()?->getName()))
    <div
        aria-hidden="true"
        class="pointer-events-none fixed inset-0 z-50"
        data-endpoint="{{ route('simulation.cursors', request()->route()->getName(), absolute: false) }}"
        x-data="{
            cursors: [],
            timer: null,
            init() {
                this.refresh();
                this.timer = setInterval(() => this.refresh(), 5000);
            },
            destroy() {
                clearInterval(this.timer);
            },
            async refresh() {
                if (document.hidden) return;
                try {
                    const response = await fetch(this.$el.dataset.endpoint, { cache: 'no-store' });
                    this.cursors = response.ok ? await response.json() : [];
                } catch {
                    this.cursors = [];
                }
            },
            location(cursor) {
                const target = cursor.target && document.querySelector(cursor.target);
                const box = target && target.getBoundingClientRect();
                if (box && box.width && box.height && box.top >= 0 && box.bottom <= innerHeight) {
                    return { left: Math.min(box.left + box.width * .64, innerWidth - 160) + 'px', top: (box.top + box.height * .55) + 'px' };
                }

                return { left: Math.min(innerWidth * cursor.x / 100, innerWidth - 160) + 'px', top: cursor.y + '%' };
            },
        }"
    >
        <span x-show="cursors.length" class="fixed bottom-3 start-3 rounded-md bg-emerald-950 px-2 py-1 text-xs text-white">Simulasi</span>

        <template x-for="cursor in cursors" :key="cursor.id">
            <div class="absolute motion-safe:transition-all motion-safe:duration-700" :style="location(cursor)">
                <svg class="size-5 fill-emerald-600 stroke-white" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linejoin="round" d="M4 3l15 9-7 1.4-3 6.6L4 3z" />
                </svg>
                <div class="ms-3 max-w-40 rounded-md bg-emerald-950 px-2 py-1 text-xs text-white shadow">
                    <strong x-text="cursor.name"></strong>
                    <span x-text="cursor.action" class="block"></span>
                </div>
            </div>
        </template>
    </div>
@endif
