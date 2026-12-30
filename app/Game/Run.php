<?php

declare(strict_types=1);

namespace App\Game;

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
    ) {}

    public static function start(Randomizer $dice = new Randomizer(new Secure)): self
    {
        $none = array_fill_keys(array_keys(Rules::GOODS), 0);
        $run = new self([
            'day' => 1, 'at' => Rules::HOME, 'cash' => Rules::CASH, 'debt' => Rules::DEBT, 'bags' => Rules::BAGS,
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
        $this->state['crew'][Rules::HOME] = 'lender';
        $free = $this->dice->shuffleArray(array_values(array_diff(array_keys(Rules::PLACES), [Rules::HOME])));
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
            'load' => $this->load(),
            'worth' => $this->worth(),
            'trips' => $this->trips(),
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
                $trips[$p] = ['fly' => $this->trip($p, 'fly'), 'charter' => $this->trip($p, 'charter')];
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
        if ($s['day'] + $days > Rules::DAYS || ($flight === 'charter' && $s['cash'] < $fare)) {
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
        $this->arrive();
        if ($this->roll() < $risk) {
            $bribe = max(150, (int) round(($s['cash'] + $this->cargoValue()) * 0.18));
            $s['encounter'] = ['type' => 'customs', 'bribe' => $bribe];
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
        $this->state['rumours'][] = [
            'place' => $this->pick(array_keys(Rules::PLACES)), 'good' => $this->pick(array_keys(Rules::GOODS)),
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
        $fresh = array_values(array_filter($s['rumours'], fn (array $r) => $r['place'] !== $s['at']
            && ! array_any($s['heard'], fn (array $h) => $same($h, $r))));
        foreach (array_slice($this->dice->shuffleArray($fresh), 0, 2) as $tip) {
            unset($tip['real']); // the player never learns whether it is true
            $s['tips'][] = $s['heard'][] = $tip;
        }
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

    // --- Customs ---

    private function solve(string $choice): bool
    {
        $s = &$this->state;
        $bribe = $s['encounter']['bribe'];
        if (! in_array($choice, ['run', 'dump', 'bribe'], true) || ($choice === 'bribe' && $s['cash'] < $bribe)) {
            return false;
        }
        $s['encounter'] = null;
        if ($choice === 'bribe') {
            $s['cash'] -= $bribe;
            $this->news('bad', 'The officer pockets '.$this->money($bribe).' and stamps your passport.');
        } elseif ($choice === 'dump') {
            foreach ($s['cargo'] as $g => $n) {
                $s['cargo'][$g] = intdiv($n, 2);
            }
            $this->warm(-15);
            $this->news('bad', 'You leave a bag going round the carousel. They surround it while you walk out.');
        } elseif ($this->roll() < $this->escapeOdds()) {
            $this->warm(8);
            $this->news('good', 'You blame the airline, loudly and at length. They wave you through.');
        } else {
            $fine = (int) round($s['cash'] * 0.2);
            $s['cash'] -= $fine;
            $s['cargo'] = $s['paid'] = array_fill_keys(array_keys(Rules::GOODS), 0);
            $s['strikes']++;
            $this->warm(-30);
            $this->news('bad', 'They open every bag. They take the goods and '.$this->money($fine).". Strike {$s['strikes']} of 3.");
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

    private function finish(string $how): true
    {
        $score = $this->worth();
        [$name, $text] = $how === 'jailed' ? Rules::JAILED
            : array_slice(array_find(Rules::RANKS, fn (array $r) => $score >= $r[0]), 1);
        $this->state['over'] = ['how' => $how, 'score' => $score, 'day' => $this->state['day'], 'rank' => $name, 'text' => $text];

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

    /** Cash, plus half price for cargo, less the debt */
    public function worth(): int
    {
        return (int) round($this->state['cash'] + $this->cargoValue() * 0.5 - $this->state['debt']);
    }

    private function cargoValue(): int
    {
        $sum = 0;
        foreach ($this->state['cargo'] as $g => $n) {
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
