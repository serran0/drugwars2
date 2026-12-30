<?php

declare(strict_types=1);

namespace App\Game;

use Random\Engine\Mt19937;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * One run of the game. The state is a plain array that goes to MySQL as JSON.
 * It holds secrets (prices elsewhere, which rumours are false): only view() may reach the browser.
 */
final class Run
{
    public function __construct(
        public array $state,
        private readonly Randomizer $dice = new Randomizer(new Secure),
    ) {
        // Runs saved before homes, guns and couriers existed carry on with these
        $this->state += [
            'days' => 30, 'home' => Rules::HOME, 'flat' => 1, 'stash' => array_fill_keys(array_keys(Rules::GOODS), 0),
            'gun' => null, 'armor' => false, 'couriers' => [],
        ];
        $this->addNewPlaces();
    }

    /** Countries added to the game after a run was saved join it, dealt the same way on every load */
    private function addNewPlaces(): void
    {
        $s = &$this->state;
        if (! $s['traits']) {
            return; // a brand new run deals everything itself
        }
        foreach (array_diff_key(Rules::PLACES, $s['traits']) as $p => $_) {
            $dice = new Randomizer(new Mt19937(crc32($p.json_encode($s['traits']['gb']).$s['home'])));
            [$cheap, $dear] = $dice->shuffleArray(array_keys(Rules::GOODS));
            $s['traits'][$p] = ['cheap' => $cheap, 'dear' => $dear];
            foreach (Rules::GOODS as $g => $good) {
                $s['drift'][$p][$g] = 0.7 + $dice->nextFloat() * 0.6;
                $s['prices'][$p][$g] = (int) round($good['base'] * $s['drift'][$p][$g] * match ($g) {
                    $cheap => Rules::CHEAP, $dear => Rules::DEAR, default => 1
                });
            }
        }
    }

    public static function start(string $home = Rules::HOME, int $days = 30, Randomizer $dice = new Randomizer(new Secure)): self
    {
        $none = array_fill_keys(array_keys(Rules::GOODS), 0);
        $run = new self([
            'day' => 1, 'days' => $days, 'at' => $home, 'home' => $home, 'cash' => Rules::CASH, 'debt' => Rules::DEBT, 'bags' => Rules::BAGS,
            'papers' => false, 'heat' => 0, 'strikes' => 0, 'cargo' => $none, 'paid' => $none,
            'traits' => [], 'crew' => [], 'drift' => [], 'prices' => [], 'seen' => [], 'rumours' => [], 'heard' => [],
            'tips' => [], 'news' => null, 'encounter' => null, 'over' => null,
        ], $dice);
        $run->deal();
        foreach (Rules::PLACES as $p => $_) {
            foreach (Rules::GOODS as $g => $_) {
                $run->state['drift'][$p][$g] = 0.7 + $run->roll() * 0.6;
            }
        }
        for ($i = 0; $i < 4; $i++) {
            $run->addRumour();
        }
        $run->reprice();
        $run->arrive();

        return $run;
    }

    /** Decide who works where, and what each country is cheap and dear for */
    private function deal(): void
    {
        $goods = array_keys(Rules::GOODS);
        foreach (Rules::PLACES as $p => $_) {
            [$cheap, $dear] = $this->dice->shuffleArray($goods);
            $this->state['traits'][$p] = ['cheap' => $cheap, 'dear' => $dear];
        }
        $home = $this->state['home'];
        $this->state['crew'][$home] = 'lender';
        $free = $this->dice->shuffleArray(array_values(array_diff(array_keys(Rules::PLACES), [$home])));
        foreach (Rules::CREW as $who => $count) {
            foreach (array_splice($free, 0, $count) as $p) {
                $this->state['crew'][$p] = $who;
            }
        }
    }

    /** Carry out one player action. False means it was not allowed, and nothing changed. */
    public function act(string $action, ?string $id = null, int $amount = 0): bool
    {
        if ($this->state['over']) {
            return false;
        }
        if ($action === 'leave') {
            return ! $this->state['encounter'] && $this->finish('left');
        }
        if ($this->state['encounter']) {
            return $action === 'solve' && $this->solve((string) $id);
        }

        return match ($action) {
            'buy' => $this->buy((string) $id, $amount),
            'sell' => $this->sell((string) $id, $amount),
            'fly', 'charter' => $this->travel((string) $id, $action),
            'repay' => $this->repay($amount),
            'borrow' => $this->borrow($amount),
            'bags' => $this->buyLuggage(),
            'papers' => $this->buyPapers(),
            'wire' => $this->wire(),
            'courier' => $this->sendCourier((string) $id),
            'stash' => $this->stash((string) $id, $amount),
            'take' => $this->take((string) $id, $amount),
            'home' => $this->moveUp(),
            'lielow' => $this->lieLow(),
            'gun' => $this->buyGun((string) $id),
            'armor' => $this->buyArmor(),
            'fixer' => $this->payFixer(),
            default => false,
        };
    }

    /** What the player is allowed to know */
    public function view(): array
    {
        $s = $this->state;
        $event = fn (string $g) => $this->event($s['at'], $g)['kind'] ?? null;

        return array_diff_key($s, array_flip(['drift', 'rumours', 'prices'])) + [
            'prices' => $s['prices'][$s['at']],
            'events' => array_combine(array_keys(Rules::GOODS), array_map($event, array_keys(Rules::GOODS))),
            'known' => $this->knownEvents(),
            'load' => $this->load(),
            'worth' => $this->worth(),
            'trips' => $this->trips(),
            'wireCost' => $s['debt'] * Rules::WIRE,
            'fight' => $this->fightOdds(),
            'escape' => $this->escapeOdds(),
            'borrowLimit' => $this->borrowLimit(),
            'fixerCost' => $this->fixerCost(),
            'nextBags' => $this->nextBags(),
        ];
    }

    // --- Trading ---

    private function buy(string $id, int $n): bool
    {
        $s = &$this->state;
        $price = $s['prices'][$s['at']][$id] ?? null;
        if (! $price || $n < 1 || $n > $this->free() || $n * $price > $s['cash']) {
            return false;
        }
        $this->stow($id, $n, $price);
        $s['cash'] -= $n * $price;

        return true;
    }

    private function sell(string $id, int $n): bool
    {
        $s = &$this->state;
        $price = $s['prices'][$s['at']][$id] ?? null;
        if (! $price || $n < 1 || $n > $s['cargo'][$id]) {
            return false;
        }
        $s['cash'] += $n * $price;
        $s['cargo'][$id] -= $n;
        if ($s['cargo'][$id] === 0) {
            $s['paid'][$id] = 0;
        }
        $this->warm(Rules::GOODS[$id]['heat'] * $n);

        return true;
    }

    private function stow(string $id, int $n, int $price): void
    {
        $s = &$this->state;
        $have = $s['cargo'][$id];
        $s['paid'][$id] = ($s['paid'][$id] * $have + $price * $n) / ($have + $n);
        $s['cargo'][$id] = $have + $n;
    }

    // --- Travel and time ---

    /** Days, fare and customs risk for flying somewhere */
    public function trip(string $to, string $flight): array
    {
        $km = Rules::distance($this->state['at'], $to);
        $f = Rules::FLIGHTS[$flight];

        return [
            'days' => $km > Rules::LONG_HAUL_KM ? 2 : 1,
            'fare' => (int) round($f['flat'] + $f['perKm'] * $km),
            'risk' => $this->customsRisk($flight),
        ];
    }

    private function trips(): array
    {
        $trips = [];
        foreach (Rules::PLACES as $p => $_) {
            if ($p !== $this->state['at']) {
                $trips[$p] = ['fly' => $this->trip($p, 'fly'), 'charter' => $this->trip($p, 'charter'), 'courier' => $this->trip($p, 'fly')['fare'] + Rules::COURIER_FEE];
            }
        }

        return $trips;
    }

    private function travel(string $to, string $flight): bool
    {
        $s = &$this->state;
        if ($to === $s['at'] || ! isset(Rules::PLACES[$to])) {
            return false;
        }
        ['days' => $days, 'fare' => $fare, 'risk' => $risk] = $this->trip($to, $flight);
        if ($s['days'] < $s['day'] + $days || ($flight === 'charter' && $s['cash'] < $fare)) {
            return false;
        }
        // Nobody gets stranded: what you can't pay for a scheduled seat goes on the debt
        $paid = min($fare, $s['cash']);
        $s['cash'] -= $paid;
        $s['debt'] += $fare - $paid;
        for ($i = 0; $i < $days; $i++) {
            $this->passDay();
        }
        $this->reprice();
        $s['at'] = $to;
        $s['news'] = null;
        $this->couriersReport();
        $this->arrive();
        if ($this->roll() < $risk) {
            $bribe = max(150, (int) round(($s['cash'] + $this->cargoValue()) * 0.18));
            $s['encounter'] = ['type' => 'customs', 'bribe' => $bribe];
        } elseif ($this->carrying() && $this->roll() < Rules::POLICE + $s['heat'] * Rules::POLICE_HEAT) {
            $bribe = max(200, (int) round(($s['cash'] + $this->cargoValue()) * 0.15));
            $s['encounter'] = ['type' => 'police', 'bribe' => $bribe];
        } elseif ($this->carrying() && $this->roll() < Rules::RIVAL) {
            $s['encounter'] = ['type' => 'rival'];
        } else {
            $this->chance();
        }

        return true;
    }

    private function passDay(): void
    {
        $s = &$this->state;
        $s['day']++;
        $s['debt'] = (int) round($s['debt'] * (1 + Rules::INTEREST));
        $this->warm(-5);
        foreach ($s['drift'] as $p => $goods) {
            foreach ($goods as $g => $d) {
                $s['drift'][$p][$g] = max(0.5, min(1.6, $d + (1 - $d) * 0.35 + ($this->roll() - 0.5) * 0.6));
            }
        }
        $current = fn (array $r) => $r['end'] >= $s['day'];
        $s['rumours'] = array_values(array_filter($s['rumours'], $current));
        $s['heard'] = array_values(array_filter($s['heard'], $current));
        for ($i = 0; $i < 2; $i++) {
            $this->addRumour();
        }
    }

    private function addRumour(): void
    {
        $start = $this->state['day'] + 1;
        // One story at a time for each drug in each country, so rumours never contradict each other
        do {
            $place = $this->pick(array_keys(Rules::PLACES));
            $good = $this->pick(array_keys(Rules::GOODS));
        } while (array_any($this->state['rumours'], fn (array $r) => $r['place'] === $place && $r['good'] === $good && $r['end'] >= $start));
        $this->state['rumours'][] = [
            'place' => $place, 'good' => $good,
            'kind' => $this->roll() < 0.5 ? 'short' : 'glut', 'start' => $start, 'end' => $start + 4,
            'real' => $this->roll() < 0.8,
        ];
    }

    private function event(string $place, string $good): ?array
    {
        $day = $this->state['day'];

        return array_find($this->state['rumours'], fn (array $r) => $r['real'] && $r['place'] === $place
            && $r['good'] === $good && $r['start'] <= $day && $day <= $r['end']);
    }

    /** Shortages and gluts the player can see today: where they are, and where a courier reported from */
    private function knownEvents(): array
    {
        $s = $this->state;
        $known = [];
        foreach ($s['seen'] as $p => $seen) {
            if ($p !== $s['at'] && ! ($seen['day'] === $s['day'] && ($seen['courier'] ?? false))) {
                continue;
            }
            foreach (Rules::GOODS as $g => $_) {
                if ($event = $this->event($p, $g)) {
                    $known[$p][$g] = $event['kind'];
                }
            }
        }

        return $known;
    }

    private function reprice(): void
    {
        foreach (Rules::PLACES as $p => $_) {
            foreach (Rules::GOODS as $g => $good) {
                $event = $this->event($p, $g);
                $bias = match ($g) {
                    $this->state['traits'][$p]['cheap'] => Rules::CHEAP, $this->state['traits'][$p]['dear'] => Rules::DEAR, default => 1
                };
                $swing = match ($event['kind'] ?? null) {
                    'short' => 2.4, 'glut' => 0.4, default => 1
                };
                $price = $good['base'] * $bias * $this->state['drift'][$p][$g] * $swing;
                // Now and then nobody is dealing in something, unless it is the talk of the town
                $this->state['prices'][$p][$g] = ! $event && $this->roll() < 0.12 ? null : max(1, (int) round($price));
            }
        }
    }

    /** Note what the player can see here, and what the local contact says */
    private function arrive(): void
    {
        $s = &$this->state;
        $s['seen'][$s['at']] = ['day' => $s['day'], 'prices' => $s['prices'][$s['at']]];
        $s['tips'] = [];
        $same = fn (array $a, array $b) => [$a['place'], $a['good'], $a['start']] === [$b['place'], $b['good'], $b['start']];
        // Only news worth flying for: you would land with at least one more day to sell
        $fresh = array_values(array_filter($s['rumours'], fn (array $r) => $r['place'] !== $s['at']
            && $this->canCatch($r, 1) && ! array_any($s['heard'], fn (array $h) => $same($h, $r))));
        $s['heard'] = array_values(array_filter($s['heard'], fn (array $r) => $this->canCatch($r)));
        foreach (array_slice($this->dice->shuffleArray($fresh), 0, 2) as $tip) {
            unset($tip['real']); // the player never learns whether it is true
            $s['tips'][] = $s['heard'][] = $tip;
        }
    }

    /** Can the player still get there before it ends, with this many days to spare? */
    private function canCatch(array $rumour, int $spare = 0): bool
    {
        $s = $this->state;
        $lands = $s['day'] + ($rumour['place'] === $s['at'] ? 0 : $this->trip($rumour['place'], 'fly')['days']);

        return $lands <= $s['days'] && $lands + $spare <= $rumour['end'];
    }

    private function chance(): void
    {
        $s = &$this->state;
        $r = $this->roll();
        if ($r < 0.07 && $this->free() > 0) {
            $g = $this->pick(['tramadol', 'fentanyl', 'heroin', 'percocet']);
            $n = min($this->free(), $this->dice->getInt(3, 10));
            $this->stow($g, $n, 0);
            $this->news('good', "Someone else’s suitcase, same colour as yours. Inside: $n packs of ".Rules::GOODS[$g]['name'].'.');
        } elseif ($r >= 0.07 && $r < 0.13 && $s['cash'] > 200) {
            $n = (int) round($s['cash'] * (0.04 + $this->roll() * 0.08));
            $s['cash'] -= $n;
            $this->news('bad', 'Light fingers in the arrivals hall. You are '.$this->money($n).' short.');
        } elseif ($r >= 0.13 && $r < 0.18) {
            $n = (int) round(150 + $s['cash'] * 0.05);
            $s['cash'] += $n;
            $this->news('good', 'An old seatmate settles a bet and hands you '.$this->money($n).'.');
        } elseif ($r >= 0.18 && $r < 0.23 && $s['heat'] > 10) {
            $this->warm(-15);
            $this->news('good', 'A mix-up in the files. Someone else is getting the attention today.');
        }
    }

    // --- Fights ---

    private function carrying(): bool
    {
        return $this->load() > 0 || $this->state['gun'] !== null;
    }

    public function fightOdds(): float
    {
        return Rules::FIGHT + ($this->state['armor'] ? Rules::ARMOR['odds'] : 0) + (Rules::GUNS[$this->state['gun']]['odds'] ?? 0);
    }

    /** Police take a fight or a bribe; a rival takes a fight or everything you carry */
    private function standOff(string $choice): bool
    {
        $s = &$this->state;
        ['type' => $type] = $e = $s['encounter'];
        if ($choice === 'fight') {
            $s['encounter'] = null;
            if ($this->roll() >= $this->fightOdds()) {
                $s['cash'] = 0;
                $this->dropGoods();
                $this->news('bad', 'You lose the fight.');
                $this->finish('killed');
            } elseif ($type === 'police') {
                $this->warm(25);
                $this->news('good', 'You fight your way out and keep everything. Every officer in town now has your description.');
            } else {
                $loot = $this->dice->getInt(300, 900) + (int) round($s['cash'] * 0.05);
                $s['cash'] += $loot;
                $this->news('good', 'They back off and leave '.$this->money($loot).' behind.');
            }

            return true;
        }
        if ($type === 'police' && $choice === 'bribe') {
            $s['encounter'] = null;
            if ($s['cash'] >= $e['bribe']) {
                $s['cash'] -= $e['bribe'];
                $this->news('bad', 'They take '.$this->money($e['bribe']).' and forget your face.');
            } else {
                // Always a way out alive, even when short of money
                $s['cash'] -= intdiv($s['cash'], 2);
                $this->dropGoods();
                $this->news('bad', 'You come up short, so they take all your drugs and half your cash.');
            }

            return true;
        }
        if ($type === 'rival' && $choice === 'yield') {
            $s['encounter'] = null;
            $this->dropGoods();
            $s['gun'] = null;
            $this->news('bad', 'You hand over every pack and your gun. They tell you never to come back.');

            return true;
        }

        return false;
    }

    private function halveGoods(): void
    {
        $this->state['cargo'] = array_map(fn (int $n) => intdiv($n, 2), $this->state['cargo']);
    }

    private function dropGoods(): void
    {
        $this->state['cargo'] = $this->state['paid'] = array_fill_keys(array_keys(Rules::GOODS), 0);
    }

    // --- Customs ---

    private function solve(string $choice): bool
    {
        $s = &$this->state;
        if ($s['encounter']['type'] !== 'customs') {
            return $this->standOff($choice);
        }
        $bribe = $s['encounter']['bribe'];
        if (! in_array($choice, ['run', 'dump', 'bribe'], true) || ($choice === 'bribe' && $s['cash'] < $bribe)) {
            return false;
        }
        $s['encounter'] = null;
        if ($choice === 'bribe') {
            $s['cash'] -= $bribe;
            $this->news('bad', 'The officer pockets '.$this->money($bribe).' and stamps your passport.');
        } elseif ($choice === 'dump') {
            $this->halveGoods();
            $this->warm(-15);
            $this->news('bad', 'You leave a bag going round the carousel. They surround it while you walk out.');
        } elseif ($this->roll() < $this->escapeOdds()) {
            $this->warm(8);
            $this->news('good', 'You blame the airline, loudly and at length. They wave you through.');
        } else {
            $fine = (int) round($s['cash'] * 0.2);
            $s['cash'] -= $fine;
            $this->dropGoods();
            $s['gun'] = null;
            $s['strikes']++;
            $this->warm(-30);
            $this->news('bad', 'They open every bag. They take the drugs, any gun and '.$this->money($fine).". Strike {$s['strikes']} of 3.");
            if ($s['strikes'] >= 3) {
                $this->finish('jailed');
            }
        }

        return true;
    }

    // --- Services, each in its own district ---

    private function repay(int $n): bool
    {
        $s = &$this->state;
        if (! $this->offers('lender') || $n < 1 || $n > min($s['cash'], $s['debt'])) {
            return false;
        }
        $s['cash'] -= $n;
        $s['debt'] -= $n;

        return true;
    }

    private function borrow(int $n): bool
    {
        if (! $this->offers('lender') || $n < 1 || $n > $this->borrowLimit()) {
            return false;
        }
        $this->state['cash'] += $n;
        $this->state['debt'] += $n;

        return true;
    }

    private function buyLuggage(): bool
    {
        $next = $this->nextBags();
        if (! $this->offers('bags') || ! $next || $this->state['cash'] < $next['cost']) {
            return false;
        }
        $this->state['cash'] -= $next['cost'];
        $this->state['bags'] = $next['size'];

        return true;
    }

    private function buyPapers(): bool
    {
        if (! $this->offers('papers') || $this->state['papers'] || $this->state['cash'] < Rules::PAPERS_COST) {
            return false;
        }
        $this->state['cash'] -= Rules::PAPERS_COST;
        $this->state['papers'] = true;

        return true;
    }

    private function payFixer(): bool
    {
        $cost = $this->fixerCost();
        if (! $this->offers('fixer') || $this->state['heat'] < 1 || $this->state['cash'] < $cost) {
            return false;
        }
        $this->state['cash'] -= $cost;
        $this->warm(-50);

        return true;
    }

    /** Clear the whole debt from anywhere, at a price */
    private function wire(): bool
    {
        $cost = $this->state['debt'] * Rules::WIRE;
        if ($cost < 1 || $this->state['cash'] < $cost) {
            return false;
        }
        $this->state['cash'] -= $cost;
        $this->state['debt'] = 0;

        return true;
    }

    // --- Couriers ---

    private function sendCourier(string $to): bool
    {
        $s = &$this->state;
        if ($to === $s['at'] || ! isset(Rules::PLACES[$to]) || count($s['couriers']) >= Rules::COURIERS
            || array_any($s['couriers'], fn (array $c) => $c['to'] === $to)) {
            return false;
        }
        ['days' => $days, 'fare' => $fare] = $this->trip($to, 'fly');
        $cost = $fare + Rules::COURIER_FEE;
        if ($s['cash'] < $cost || $s['days'] < $s['day'] + $days) {
            return false;
        }
        $s['cash'] -= $cost;
        $due = $s['day'] + $days;
        $s['couriers'][] = ['to' => $to, 'due' => $due, 'until' => $due + Rules::COURIER_STAY - 1];

        return true;
    }

    private function couriersReport(): void
    {
        $s = &$this->state;
        foreach ($s['couriers'] as $c) {
            if ($s['day'] >= $c['due'] && $s['day'] <= $c['until']) {
                $s['seen'][$c['to']] = ['day' => $s['day'], 'prices' => $s['prices'][$c['to']], 'courier' => true];
            }
        }
        $s['couriers'] = array_values(array_filter($s['couriers'], fn (array $c) => $c['until'] > $s['day']));
    }

    // --- Home and the gun store ---

    private function atHome(): bool
    {
        return $this->state['at'] === $this->state['home'];
    }

    private function stash(string $id, int $n): bool
    {
        $s = &$this->state;
        $room = Rules::HOMES[$s['flat']]['stash'] - array_sum($s['stash']);
        if (! $this->atHome() || $n < 1 || $n > ($s['cargo'][$id] ?? 0) || $n > $room) {
            return false;
        }
        $s['cargo'][$id] -= $n;
        $s['stash'][$id] += $n;
        if ($s['cargo'][$id] === 0) {
            $s['paid'][$id] = 0;
        }

        return true;
    }

    private function take(string $id, int $n): bool
    {
        if (! $this->atHome() || $n < 1 || $n > ($this->state['stash'][$id] ?? 0) || $n > $this->free()) {
            return false;
        }
        $this->state['stash'][$id] -= $n;
        // What it cost is forgotten in the stash; count it at a typical price
        $this->stow($id, $n, Rules::GOODS[$id]['base']);

        return true;
    }

    /** Stay in for a day. Nicer homes hide you better; the total includes the usual daily fade. */
    private function lieLow(): bool
    {
        $s = &$this->state;
        if (! $this->atHome() || $s['day'] >= $s['days']) {
            return false;
        }
        $before = $s['heat'];
        $this->passDay();
        $s['heat'] = max(0, $before - Rules::HOMES[$s['flat']]['hide']);
        $this->reprice();
        $this->couriersReport();
        $this->arrive();
        $this->news('good', $before > 0 ? 'You keep the curtains shut for a day. Heat down '.round($before - $s['heat']).'.' : 'You keep the curtains shut for a day. Nobody was looking anyway.');

        return true;
    }

    private function moveUp(): bool
    {
        $s = &$this->state;
        $next = Rules::HOMES[$s['flat'] + 1] ?? null;
        $cost = ($next['price'] ?? 0) - Rules::HOMES[$s['flat']]['price'];
        if (! $this->atHome() || ! Rules::PLANS[$s['days']]['property'] || ! $next || $s['cash'] < $cost) {
            return false;
        }
        $s['cash'] -= $cost;
        $s['flat']++;

        return true;
    }

    /** One gun at a time, and only a better one than you have */
    private function buyGun(string $id): bool
    {
        $s = &$this->state;
        $gun = Rules::GUNS[$id] ?? null;
        if (! $this->atHome() || ! $gun || $s['cash'] < $gun['price'] || $gun['odds'] <= (Rules::GUNS[$s['gun']]['odds'] ?? 0)) {
            return false;
        }
        $s['cash'] -= $gun['price'];
        $s['gun'] = $id;

        return true;
    }

    private function buyArmor(): bool
    {
        if (! $this->atHome() || $this->state['armor'] || $this->state['cash'] < Rules::ARMOR['price']) {
            return false;
        }
        $this->state['cash'] -= Rules::ARMOR['price'];
        $this->state['armor'] = true;

        return true;
    }

    private function finish(string $how): true
    {
        $score = $this->worth($how);
        [$name, $text] = match ($how) {
            'jailed' => Rules::JAILED,
            'killed' => Rules::KILLED,
            default => array_slice(array_find(Rules::RANKS, fn (array $r) => $score >= $r[0] * Rules::PLANS[$this->state['days']]['rankScale']), 1),
        };
        $this->state['over'] = ['how' => $how, 'score' => $score, 'day' => $this->state['day'], 'rank' => $name, 'text' => $text, 'homeValue' => $this->homeValue($how)];

        return true;
    }

    // --- Sums ---

    public function load(): int
    {
        return array_sum($this->state['cargo']);
    }

    public function free(): int
    {
        return $this->state['bags'] - $this->load();
    }

    /** What the home adds to the score: all it cost if you get out of a run with property, else a forced sale */
    private function homeValue(string $how): int
    {
        $rate = $how === 'left' && Rules::PLANS[$this->state['days']]['property'] ? 1 : Rules::RESALE;

        return (int) round(Rules::HOMES[$this->state['flat']]['price'] * $rate);
    }

    /** Cash, plus half price for drugs, plus the home, less the debt */
    public function worth(string $how = 'left'): int
    {
        return (int) round($this->state['cash'] + ($this->cargoValue() + $this->valueOf($this->state['stash'])) * 0.5
            + $this->homeValue($how) - $this->state['debt']);
    }

    private function cargoValue(): int
    {
        return $this->valueOf($this->state['cargo']);
    }

    private function valueOf(array $goods): int
    {
        $sum = 0;
        foreach ($goods as $g => $n) {
            $sum += $n * ($this->state['prices'][$this->state['at']][$g] ?? Rules::GOODS[$g]['base']);
        }

        return $sum;
    }

    public function customsRisk(string $flight): float
    {
        return $this->load() ? (0.08 + $this->state['heat'] * 0.006) * Rules::FLIGHTS[$flight]['risk'] : 0.0;
    }

    private function escapeOdds(): float
    {
        return max(0.1, min(0.95, 0.55 + ($this->state['papers'] ? 0.25 : 0) - $this->state['heat'] * 0.002));
    }

    private function borrowLimit(): int
    {
        return max(0, Rules::BORROW_LIMIT - $this->state['debt']);
    }

    private function fixerCost(): int
    {
        return max(300, (int) round($this->state['cash'] * 0.06));
    }

    private function nextBags(): ?array
    {
        $size = array_find(array_keys(Rules::LUGGAGE), fn (int $size) => $size > $this->state['bags']);

        return $size ? ['size' => $size, 'cost' => Rules::LUGGAGE[$size]] : null;
    }

    private function offers(string $service): bool
    {
        return ($this->state['crew'][$this->state['at']] ?? null) === $service;
    }

    private function warm(float $by): void
    {
        $this->state['heat'] = max(0, min(100, $this->state['heat'] + $by));
    }

    private function news(string $tone, string $text): void
    {
        $this->state['news'] = ['tone' => $tone, 'text' => $text];
    }

    private function money(int $n): string
    {
        return '$'.number_format($n);
    }

    private function roll(): float
    {
        return $this->dice->nextFloat();
    }

    private function pick(array $list): mixed
    {
        return $list[$this->dice->getInt(0, count($list) - 1)];
    }
}
