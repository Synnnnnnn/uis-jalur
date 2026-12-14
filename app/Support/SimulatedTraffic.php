<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * @phpstan-type Event array{id: int, name: string, screen: string, page: string, action: string, target: string|null, x: int, y: int}
 * @phpstan-type State array{started: int|null, stopped: int|null, cursors: bool, dataset?: bool}
 * @phpstan-type Frame array{active: int, events: list<Event>, latest: int}
 */
class SimulatedTraffic
{
    public const PROFILES = 300;

    private const INTERVAL = 5;

    public const OTHER_TAB = 'Beralih tab';

    private const CACHE_KEY = 'uis-jalur.simulated-traffic';

    private const SCREENS = [
        'login' => ['Log masuk', [
            ['Klik ruang e-mel', 'input[name=email]'],
            ['Klik ruang kata laluan', 'input[name=password]'],
            ['Klik Ingat saya', 'input[name=remember]'],
            ['Klik Log masuk', '[data-test="login-button"]'],
        ]],
        'password.request' => ['Lupa kata laluan', [
            ['Klik ruang e-mel', 'input[name=email]'],
            ['Klik butang tetapan semula', 'button[type=submit]'],
        ]],
        'dashboard' => ['Papan pemuka', [
            ['Klik pautan LNPT saya', 'a[href$="/lnpt-saya"]'],
            ['Semak paparan ringkasan', 'main'],
        ]],
        'lnpt.mine' => ['LNPT saya', [
            ['Klik buka rekod LNPT', 'a[href*="/lnpt/"]'],
            ['Semak senarai kitaran', 'main'],
        ]],
        'lnpt.fill' => ['Borang LNPT', [
            ['Tukar tab komponen', '[role=tablist]'],
            ['Semak bahagian bukti', 'main'],
        ]],
        'review.index' => ['Penilaian', [
            ['Klik buka penilaian', 'a[href*="/penilaian/"]'],
            ['Semak senarai penilaian', 'main'],
        ]],
        'review.show' => ['Borang penilaian', [
            ['Tukar tab semakan', '[role=tablist]'],
            ['Semak ringkasan penilaian', 'main'],
        ]],
    ];

    /** @return State */
    public function state(): array
    {
        return Cache::get(self::CACHE_KEY, ['started' => null, 'stopped' => null, 'cursors' => false]);
    }

    public function hasDataset(): bool
    {
        $state = $this->state();

        return ($state['dataset'] ?? false) && $this->running($state);
    }

    public function toggleData(DemoDataset $dataset): void
    {
        Cache::lock(self::CACHE_KEY.'.lock', 30)->block(5, function () use ($dataset): void {
            $state = $this->state();

            if ($this->running($state) && ($state['dataset'] ?? false)) {
                $state['stopped'] = now()->getTimestamp();
            } else {
                $dataset->prepare();
                $state['dataset'] = true;
                $state['started'] = now()->getTimestamp();
                $state['stopped'] = null;
            }

            Cache::forever(self::CACHE_KEY, $state);
        });
    }

    public function toggleCursors(): void
    {
        Cache::lock(self::CACHE_KEY.'.lock', 30)->block(5, function (): void {
            $state = $this->state();
            $state['cursors'] = ! $state['cursors'];
            Cache::forever(self::CACHE_KEY, $state);
        });
    }

    /** @param State $state */
    public function running(array $state): bool
    {
        return $state['started'] !== null && $state['stopped'] === null;
    }

    public function showsCursors(?string $screen): bool
    {
        $state = $this->state();

        return isset(self::SCREENS[$screen]) && $state['cursors'] && $this->running($state);
    }

    /** @return list<Event> */
    public function cursors(string $screen): array
    {
        $state = $this->state();
        if (! isset(self::SCREENS[$screen]) || ! $state['cursors'] || ! $this->running($state)) {
            return [];
        }

        $frame = $this->frameAt($state);

        // Only people looking at this page right now: someone who switched to another browser
        // tab is still on the site but is not looking here, so their cursor is not shown.
        return array_values(array_filter(
            $frame['events'],
            fn (array $event): bool => $event['screen'] === $screen && $event['action'] !== self::OTHER_TAB,
        ));
    }

    /** @return Frame */
    public function activity(): array
    {
        return $this->frameAt($this->state());
    }

    /** @return array{events: list<array{id: int, name: string, screen: string, page: string, action: string, target: string|null, x: int, y: int, time: int}>, older: bool} */
    public function log(int $offset = 0): array
    {
        $state = $this->state();
        if ($state['started'] === null) {
            return ['events' => [], 'older' => false];
        }

        $latest = $this->frameAt($state)['latest'];
        $first = max(0, $latest - ($offset * 4));
        $last = max(0, $first - 3);
        $events = [];

        for ($frame = $first; $frame >= $last; $frame--) {
            foreach ($this->events($frame) as $event) {
                $events[] = $event + ['time' => $state['started'] + ($frame * self::INTERVAL)];
            }
        }

        return ['events' => $events, 'older' => $last > 0];
    }

    /**
     * @param  State  $state
     * @return Frame
     */
    private function frameAt(array $state): array
    {
        if ($state['started'] === null) {
            return ['active' => 0, 'events' => [], 'latest' => 0];
        }

        $tick = intdiv(max(0, ($state['stopped'] ?? now()->getTimestamp()) - $state['started']), self::INTERVAL);
        $events = $this->events($tick);

        return ['active' => $this->running($state) ? count($events) : 0, 'events' => $events, 'latest' => $tick];
    }

    /** @return list<array{id: int, name: string, screen: string, page: string, action: string, target: string|null, x: int, y: int}> */
    public static function profileName(int $id): string
    {
        $names = ['Aina', 'Amir', 'Balqis', 'Danish', 'Farah', 'Faris', 'Hana', 'Hariz', 'Idris', 'Iman', 'Jannah', 'Kamal', 'Laila', 'Mira', 'Nadia', 'Naufal', 'Rania', 'Rayyan', 'Sara', 'Sofea', 'Taufik', 'Umairah', 'Wafi', 'Yasmin', 'Zara'];
        $initials = ['A', 'B', 'D', 'F', 'H', 'I', 'K', 'M', 'N', 'R', 'S', 'Z'];

        return $names[$id % count($names)].' '.$initials[intdiv($id, count($names))].'.';
    }

    /** @return list<Event> */
    private function events(int $tick): array
    {
        $screens = ['login', 'login', ...array_keys(self::SCREENS)];
        $events = [];
        $active = 9 + (intdiv($tick, 5) % 5);

        for ($slot = 0; $slot < $active; $slot++) {
            $id = (intdiv($tick + $slot * 2, 9) * 19 + $slot * 23) % self::PROFILES;
            $screen = $screens[($slot + intdiv($tick + $slot % 4, 4)) % count($screens)];
            [$page, $actions] = self::SCREENS[$screen];
            $phase = ($tick + $slot * 3) % 8;
            [$action, $target] = match ($phase) {
                0, 1 => ['AFK', null],
                2 => [self::OTHER_TAB, null],
                3 => ['Menatal halaman', null],
                4 => ['Melihat halaman', null],
                default => $actions[($tick + $slot) % count($actions)],
            };
            $positionTick = $phase < 2 ? $tick - $phase : $tick;

            $events[] = [
                'id' => $id,
                'name' => self::profileName($id),
                'screen' => $screen,
                'page' => $page,
                'action' => $action,
                'target' => $target,
                'x' => 15 + (($id * 13 + $positionTick * 17) % 69),
                'y' => 17 + (($id * 17 + $positionTick * 11) % 68),
            ];
        }

        return $events;
    }
}
