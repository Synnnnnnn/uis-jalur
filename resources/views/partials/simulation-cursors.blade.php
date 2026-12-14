{{--
| Fictional cursors for the local demo (Simulate). Only people on this page are shown; someone
| who switched to another browser tab is left out by the server. Each cursor moves like a hand on
| a mouse: a curved path, a quick start and a slow finish, a small overshoot that gets corrected,
| a little drift while resting. Cursors that arrive pop in; cursors that leave pop out.
--}}
@if (app()->isLocal() && app(\App\Support\SimulatedTraffic::class)->showsCursors(request()->route()?->getName()))
    <style>
        .uis-sim-cursor { position: absolute; left: 0; top: 0; will-change: transform; }
        .uis-sim-cursor-body { transform-origin: 2px 2px; }
        .uis-sim-cursor.is-entering .uis-sim-cursor-body { animation: uis-sim-pop-in .42s cubic-bezier(.2, .9, .3, 1.35) both; }
        .uis-sim-cursor.is-leaving .uis-sim-cursor-body { animation: uis-sim-pop-out .32s cubic-bezier(.5, 0, .9, .4) both; }
        .uis-sim-cursor-label { transition: opacity .2s; }
        @keyframes uis-sim-pop-in {
            0% { opacity: 0; transform: scale(0); }
            60% { opacity: 1; transform: scale(1.18); }
            100% { opacity: 1; transform: scale(1); }
        }
        @keyframes uis-sim-pop-out {
            0% { opacity: 1; transform: scale(1); }
            35% { opacity: 1; transform: scale(1.22); }
            100% { opacity: 0; transform: scale(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .uis-sim-cursor.is-entering .uis-sim-cursor-body,
            .uis-sim-cursor.is-leaving .uis-sim-cursor-body { animation-duration: 1ms; }
        }
    </style>

    <script>
        window.uisSimCursors ??= function () {
            const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
            const rand = (min, max) => min + Math.random() * (max - min);
            // Minimum-jerk profile: how a hand speeds up and slows down on a straight reach.
            const ease = (t) => t * t * t * (10 - 15 * t + 6 * t * t);
            const bezier = (p0, p1, p2, p3, t) => {
                const u = 1 - t;
                return u * u * u * p0 + 3 * u * u * t * p1 + 3 * u * t * t * p2 + t * t * t * p3;
            };

            // Kept outside Alpine's reactive state: the animation loop touches it every frame.
            const cursors = new Map();

            return {
                timer: null,
                frame: null,
                count: 0,

                init() {
                    this.refresh();
                    this.timer = setInterval(() => this.refresh(), 5000);
                    const loop = (now) => {
                        this.tick(now);
                        this.frame = requestAnimationFrame(loop);
                    };
                    this.frame = requestAnimationFrame(loop);
                },

                destroy() {
                    clearInterval(this.timer);
                    cancelAnimationFrame(this.frame);
                },

                async refresh() {
                    if (document.hidden) return;
                    let list = [];
                    try {
                        const response = await fetch(this.$el.dataset.endpoint, { cache: 'no-store' });
                        list = response.ok ? await response.json() : [];
                    } catch {
                        list = [];
                    }
                    this.sync(list);
                },

                // Where this person is looking: the element they act on, or a spot on the page.
                target(data) {
                    const el = data.target && document.querySelector(data.target);
                    const box = el && el.getBoundingClientRect();
                    let x, y;
                    if (box && box.width && box.height && box.top >= 0 && box.bottom <= innerHeight) {
                        x = box.left + box.width * rand(.35, .75);
                        y = box.top + box.height * rand(.35, .7);
                    } else {
                        x = innerWidth * data.x / 100;
                        y = innerHeight * data.y / 100;
                    }
                    return { x: Math.min(Math.max(x, 4), innerWidth - 170), y: Math.min(Math.max(y, 4), innerHeight - 40) };
                },

                sync(list) {
                    const seen = new Set();
                    for (const data of list) {
                        seen.add(data.id);
                        const goal = this.target(data);
                        let cursor = cursors.get(data.id);
                        if (! cursor || cursor.leaving) {
                            if (cursor) cursor.el.remove();
                            cursor = this.create(data, goal);
                        } else if (data.action !== 'AFK') {
                            // People react at different moments, not on the same server tick.
                            clearTimeout(cursor.wait);
                            cursor.wait = setTimeout(() => this.moveTo(cursor, goal), rand(0, 2600));
                        }
                        cursor.afk = data.action === 'AFK';
                        cursor.name.textContent = data.name;
                        cursor.action.textContent = data.action;
                    }
                    for (const [id, cursor] of cursors) {
                        if (! seen.has(id) && ! cursor.leaving) this.remove(id, cursor);
                    }
                    this.updateBadge();
                },

                create(data, goal) {
                    const el = document.createElement('div');
                    el.className = 'uis-sim-cursor is-entering';
                    el.innerHTML = `<div class="uis-sim-cursor-body">
                        <svg class="size-5 fill-emerald-600 stroke-white" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linejoin="round" d="M4 3l15 9-7 1.4-3 6.6L4 3z"/></svg>
                        <div class="uis-sim-cursor-label ms-3 max-w-40 rounded-md bg-emerald-950 px-2 py-1 text-xs text-white shadow"><strong></strong><span class="block"></span></div>
                    </div>`;
                    this.$refs.layer.appendChild(el);
                    el.addEventListener('animationend', () => el.classList.remove('is-entering'), { once: true });
                    const cursor = {
                        el, x: goal.x, y: goal.y, path: null, wait: null, leaving: false, afk: false,
                        seed: rand(0, 1000), drift: rand(.6, 1.6),
                        name: el.querySelector('strong'), action: el.querySelector('span'),
                    };
                    cursors.set(data.id, cursor);
                    this.place(cursor, cursor.x, cursor.y);
                    return cursor;
                },

                remove(id, cursor) {
                    cursor.leaving = true;
                    clearTimeout(cursor.wait);
                    cursor.el.classList.remove('is-entering');
                    cursor.el.classList.add('is-leaving');
                    setTimeout(() => {
                        cursor.el.remove();
                        if (cursors.get(id) === cursor) cursors.delete(id);
                        this.updateBadge();
                    }, 360);
                },

                // A curved reach, sometimes overshooting a little and then correcting.
                moveTo(cursor, goal, correction = false) {
                    if (cursor.leaving) return;
                    if (reduced) {
                        cursor.x = goal.x; cursor.y = goal.y;
                        return;
                    }
                    const dx = goal.x - cursor.x, dy = goal.y - cursor.y;
                    const distance = Math.hypot(dx, dy);
                    if (distance < 2) return;

                    let end = goal, then = null;
                    if (! correction && distance > 140 && Math.random() < .45) {
                        const over = rand(.03, .08);
                        end = { x: goal.x + dx * over + rand(-6, 6), y: goal.y + dy * over + rand(-6, 6) };
                        then = goal;
                    }

                    // Bend the path to one side, as a wrist pivots.
                    const bend = (correction ? rand(-.05, .05) : rand(-.28, .28)) * distance;
                    const nx = -dy / distance, ny = dx / distance;
                    const c1 = { x: cursor.x + dx * rand(.2, .4) + nx * bend, y: cursor.y + dy * rand(.2, .4) + ny * bend };
                    const c2 = { x: cursor.x + dx * rand(.6, .85) + nx * bend * .5, y: cursor.y + dy * rand(.6, .85) + ny * bend * .5 };

                    // Fitts's law: longer reaches take longer, but not proportionally.
                    const duration = correction
                        ? rand(140, 240)
                        : (220 + 190 * Math.log2(1 + distance / 28)) * rand(.85, 1.25);

                    cursor.path = { from: { x: cursor.x, y: cursor.y }, c1, c2, to: end, start: performance.now(), duration, then };
                },

                tick(now) {
                    for (const cursor of cursors.values()) {
                        if (cursor.leaving) continue;
                        const path = cursor.path;
                        if (path) {
                            const t = Math.min(1, (now - path.start) / path.duration);
                            const e = ease(t);
                            const shake = (1 - t) * .8;
                            cursor.x = bezier(path.from.x, path.c1.x, path.c2.x, path.to.x, e) + rand(-shake, shake);
                            cursor.y = bezier(path.from.y, path.c1.y, path.c2.y, path.to.y, e) + rand(-shake, shake);
                            if (t >= 1) {
                                cursor.x = path.to.x; cursor.y = path.to.y;
                                cursor.path = null;
                                if (path.then) {
                                    const next = path.then;
                                    cursor.wait = setTimeout(() => this.moveTo(cursor, next, true), rand(60, 180));
                                }
                            }
                            this.place(cursor, cursor.x, cursor.y);
                        } else if (! cursor.afk && ! reduced) {
                            // A resting hand is never perfectly still.
                            const s = now / 1000 * cursor.drift + cursor.seed;
                            const ox = Math.sin(s * .9) * 1.6 + Math.sin(s * 2.3) * .7;
                            const oy = Math.cos(s * .7) * 1.3 + Math.sin(s * 1.9) * .6;
                            this.place(cursor, cursor.x + ox, cursor.y + oy);
                        }
                    }
                },

                place(cursor, x, y) {
                    cursor.el.style.transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
                },

                updateBadge() {
                    this.count = [...cursors.values()].filter((c) => ! c.leaving).length;
                },
            };
        };
    </script>

    <div
        aria-hidden="true"
        class="pointer-events-none fixed inset-0 z-50 overflow-hidden"
        data-endpoint="{{ route('simulation.cursors', request()->route()->getName(), absolute: false) }}"
        x-data="uisSimCursors()"
    >
        <span x-show="count" x-cloak class="fixed bottom-3 start-3 rounded-md bg-emerald-950 px-2 py-1 text-xs text-white">Simulasi</span>
        <div x-ref="layer"></div>
    </div>
@endif
