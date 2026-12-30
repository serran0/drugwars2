<?php

namespace Tests\Unit;

use App\Game\Rules;
use App\Game\Run;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class RunTest extends TestCase
{
    private function run_(int $seed, array $set = []): Run
    {
        $dice = new Randomizer(new Mt19937($seed));

        return new Run(array_replace(Run::start(dice: $dice)->state, $set), $dice);
    }

    /** A sensible player: buys what is cheap here, flies to the nearest place where it is dear. */
    private function play(int $seed, int $days = 30): Run
    {
        $run = $this->run_($seed, ['days' => $days]);
        for ($i = 0; $i < 400 && ! $run->state['over']; $i++) {
            $s = $run->state;
            if ($s['encounter']) {
                $run->act('solve', match ($s['encounter']['type']) {
                    'rival' => 'yield',
                    'police' => 'bribe',
                    default => $s['cash'] >= $s['encounter']['bribe'] ? 'bribe' : 'dump',
                });
                $this->assertSane($run);

                continue;
            }
            $price = $s['prices'][$s['at']];
            foreach (Rules::GOODS as $g => $good) {
                if ($price[$g] && $s['cargo'][$g] && ($s['day'] >= $days - 1 || $price[$g] > $good['base'])) {
                    $run->act('sell', $g, $s['cargo'][$g]);
                }
            }
            $run->act('repay', null, min($run->state['cash'], $run->state['debt']) * (int) ($run->state['cash'] > 2 * $run->state['debt']));
            $run->act('bags');
            if ($run->state['cash'] > 2 * (Rules::HOMES[$run->state['flat'] + 1]['price'] ?? PHP_INT_MAX)) {
                $run->act('home');
            }
            $run->act('fixer');
            if ($run->state['day'] >= $days - 1) {
                $run->act('leave');
                break;
            }
            $best = null;
            foreach (Rules::GOODS as $g => $good) {
                $n = $price[$g] ? min($run->free(), intdiv($run->state['cash'], $price[$g])) : 0;
                $gain = $n * ($good['base'] * 1.2 - (float) $price[$g]);
                if ($n && $gain > ($best[1] ?? 0)) {
                    $best = [$g, $gain, $n];
                }
            }
            if ($best) {
                $run->act('buy', $best[0], $best[2]);
            }
            $carried = array_keys(array_filter($run->state['cargo']));
            $to = array_filter(array_keys(Rules::PLACES), fn ($p) => $p !== $s['at'] && (! $carried || in_array($s['traits'][$p]['dear'], $carried, true)))
                ?: array_diff(array_keys(Rules::PLACES), [$s['at']]);
            usort($to, fn ($a, $b) => Rules::distance($s['at'], $a) <=> Rules::distance($s['at'], $b));
            $run->act('fly', $to[0]);
            $this->assertSane($run);
        }

        return $run;
    }

    private function assertSane(Run $run): void
    {
        $s = $run->state;
        $this->assertIsInt($s['cash']);
        $this->assertGreaterThanOrEqual(0, $s['cash']);
        $this->assertGreaterThanOrEqual(0, $s['debt']);
        $this->assertGreaterThanOrEqual(0, min($s['cargo']));
        $this->assertGreaterThanOrEqual(0, $run->free());
        $this->assertLessThanOrEqual($s['days'], $s['day']);
        $this->assertTrue($s['heat'] >= 0 && $s['heat'] <= 100);
    }

    #[TestWith([30])]
    #[TestWith([90])]
    public function test_hundreds_of_full_runs_stay_sane_and_end(int $days): void
    {
        $scores = [];
        for ($i = 1; $i <= 300; $i++) {
            $run = $this->play($i, $days);
            $this->assertNotNull($run->state['over']);
            $scores[] = $run->state['over']['score'];
        }
        sort($scores);
        if (getenv('SHOW_SCORES')) {
            fwrite(STDERR, "\n$days days, scores p10/p50/p90/max: {$scores[30]} {$scores[150]} {$scores[270]} {$scores[299]}\n");
        }
    }

    public function test_the_same_dice_give_the_same_run(): void
    {
        $this->assertSame($this->play(7)->state, $this->play(7)->state);
    }

    public function test_there_are_thirty_five_countries_with_a_lender_at_home(): void
    {
        $this->assertCount(35, Rules::PLACES);
        $crew = $this->run_(1)->state['crew'];
        $this->assertSame('lender', $crew[Rules::HOME]);
        $this->assertCount(array_sum(Rules::CREW) + 1, $crew);
        $this->assertEqualsWithDelta(344, Rules::distance('gb', 'fr'), 15);
        $this->assertEqualsWithDelta(18340, Rules::distance('gb', 'nz'), 100);
    }

    public static function badTrades(): array
    {
        return [['buy', 'tramadol', 0], ['buy', 'tramadol', -5], ['buy', 'tramadol', 41], ['buy', 'gold', 1], ['sell', 'tramadol', 1], ['fly', 'gb', 0], ['fly', 'xx', 0], ['bags', null, 0], ['hack', null, 0]];
    }

    #[DataProvider('badTrades')]
    public function test_moves_against_the_rules_change_nothing(string $action, ?string $id, int $n): void
    {
        $run = $this->run_(3);
        $before = $run->state;
        $this->assertFalse($run->act($action, $id, $n));
        $this->assertSame($before, $run->state);
    }

    public function test_customs_block_everything_until_resolved(): void
    {
        $run = $this->run_(2, ['encounter' => ['type' => 'customs', 'bribe' => 9999999]]);
        $run->state['cargo']['tramadol'] = 11;
        $this->assertFalse($run->act('fly', 'fr'));
        $this->assertFalse($run->act('leave'));
        $this->assertFalse($run->act('solve', 'bribe'));
        $this->assertTrue($run->act('solve', 'dump'));
        $this->assertSame(5, $run->state['cargo']['tramadol']);
    }

    public function test_the_third_strike_ends_the_run(): void
    {
        for ($i = 1; $i < 50; $i++) {
            $run = $this->run_($i, ['strikes' => 2, 'encounter' => ['type' => 'customs', 'bribe' => 1]]);
            $run->act('solve', 'run');
            if ($run->state['over']) {
                $this->assertSame('jailed', $run->state['over']['how']);

                return;
            }
        }
        $this->fail('Never caught');
    }

    public function test_a_broke_player_can_still_fly_but_not_charter_or_overstay(): void
    {
        $run = $this->run_(4, ['cash' => 0]);
        $this->assertFalse($run->act('charter', 'fr'));
        $this->assertTrue($run->act('fly', 'fr'));
        $this->assertGreaterThan(5250, $run->state['debt']);
        $late = $this->run_(4, ['day' => 29]);
        $this->assertFalse($late->act('fly', 'nz'), 'long haul takes two days');
        $this->assertTrue($late->act('fly', 'fr'));
    }

    public function test_the_home_country_is_chosen_and_has_the_lender(): void
    {
        $run = Run::start('jp', dice: new Randomizer(new Mt19937(1)));
        $this->assertSame(['jp', 'jp', 'lender'], [$run->state['at'], $run->state['home'], $run->state['crew']['jp']]);
    }

    public function test_the_stash_is_limited_and_only_open_at_home(): void
    {
        $run = $this->run_(1, ['days' => 90, 'bags' => 160, 'cash' => 400000]);
        $run->state['cargo']['heroin'] = 50;
        $this->assertFalse($run->act('stash', 'heroin', 41));
        $this->assertTrue($run->act('stash', 'heroin', 40));
        $this->assertFalse($run->act('stash', 'heroin', 1));
        $this->assertTrue($run->act('home'));
        $this->assertSame(385000, $run->state['cash']);
        $this->assertTrue($run->act('stash', 'heroin', 10));
        $this->assertTrue($run->act('take', 'heroin', 5));
        $this->assertSame([5, 45], [$run->state['cargo']['heroin'], $run->state['stash']['heroin']]);
        $this->assertTrue($run->act('home') && $run->act('home'));
        $this->assertSame(150000, $run->state['cash'], 'moving up costs the difference');
        $this->assertFalse($run->act('home'));
        $run->state['at'] = 'fr';
        $this->assertFalse($run->act('take', 'heroin', 1));
        $this->assertFalse($run->act('gun', 'colt'));
    }

    public function test_only_the_long_run_sells_apartments_and_goes_past_day_30(): void
    {
        $short = $this->run_(1, ['cash' => 400000]);
        $this->assertFalse($short->act('home'));
        $this->assertFalse($this->run_(1, ['day' => 30])->act('fly', 'fr'));
        $long = $this->run_(1, ['days' => 90, 'day' => 30, 'cash' => 400000]);
        $this->assertTrue($long->act('home'));
        $this->assertTrue($long->act('fly', 'fr'));
        $this->assertFalse($this->run_(1, ['days' => 90, 'day' => 90])->act('fly', 'fr'));
    }

    public function test_getting_out_of_the_long_run_pays_the_full_price_of_the_home(): void
    {
        $set = ['days' => 90, 'flat' => 3, 'cash' => 10000, 'debt' => 0];
        $out = $this->run_(1, $set);
        $this->assertSame(70000, $out->view()['worth']);
        $out->act('leave');
        $this->assertSame([70000, 60000], [$out->state['over']['score'], $out->state['over']['homeValue']]);
        for ($i = 1; $i < 50; $i++) {
            $dead = $this->run_($i, $set + ['encounter' => ['type' => 'rival']]);
            $dead->act('solve', 'fight');
            if ($dead->state['over']) {
                $this->assertSame(45000, $dead->state['over']['score'], 'cash is lost and the home goes for 75%');

                return;
            }
        }
        $this->fail('Never lost');
    }

    public function test_lying_low_costs_a_day_and_hides_you_better_in_nicer_homes(): void
    {
        foreach ([1 => 20, 2 => 25, 3 => 30, 4 => 40] as $flat => $drop) {
            $run = $this->run_(1, ['days' => 90, 'flat' => $flat, 'heat' => 60]);
            $this->assertTrue($run->act('lielow'));
            $this->assertEquals([60 - $drop, 2, 5250], [$run->state['heat'], $run->state['day'], $run->state['debt']]);
            $this->assertSame(2, $run->state['seen']['gb']['day']);
        }
        $this->assertFalse($this->run_(1, ['at' => 'fr', 'heat' => 60])->act('lielow'));
        $this->assertFalse($this->run_(1, ['day' => 30, 'heat' => 60])->act('lielow'));
        $cool = $this->run_(1, ['heat' => 3]);
        $cool->act('lielow');
        $this->assertEquals(0, $cool->state['heat']);
    }

    public function test_new_countries_join_a_run_saved_before_they_existed(): void
    {
        $old = $this->run_(1)->state;
        foreach (['se', 'co', 'ua', 'ro', 'ly'] as $p) {
            unset($old['traits'][$p], $old['drift'][$p], $old['prices'][$p], $old['crew'][$p]);
        }
        $run = new Run($old);
        $this->assertSame($run->view()['traits'], (new Run($old))->view()['traits'], 'the same on every load');
        $this->assertCount(35, $run->view()['traits']);
        foreach (['se', 'co', 'ua', 'ro', 'ly'] as $p) {
            $run->state['encounter'] = null;
            $this->assertTrue($run->act('fly', $p));
            $this->assertCount(8, $run->view()['prices']);
        }
    }

    public function test_wiring_the_debt_costs_double_from_anywhere(): void
    {
        $run = $this->run_(1, ['at' => 'fr', 'cash' => 9999]);
        $this->assertFalse($run->act('wire'));
        $run->state['cash'] = 10500;
        $this->assertTrue($run->act('wire'));
        $this->assertSame([500, 0], [$run->state['cash'], $run->state['debt']]);
        $this->assertFalse($run->act('wire'));
    }

    public function test_a_courier_costs_fee_and_ticket_and_reports_true_prices(): void
    {
        $run = $this->run_(6);
        $cost = 200 + $run->trip('fr', 'fly')['fare'];
        $this->assertTrue($run->act('courier', 'fr'));
        $this->assertSame(2000 - $cost, $run->state['cash']);
        $this->assertFalse($run->act('courier', 'fr'), 'one per country');
        $this->assertFalse($run->act('courier', 'gb'));
        $this->assertArrayNotHasKey('fr', $run->state['seen']);
        foreach (['de', 'nl', 'de', 'nl'] as $i => $to) {
            $run->state['encounter'] = null;
            $this->assertTrue($run->act('fly', $to));
            if ($i < 3) {
                $this->assertSame($run->state['day'], $run->state['seen']['fr']['day']);
                $this->assertSame($run->state['prices']['fr'], $run->state['seen']['fr']['prices']);
            }
        }
        $this->assertSame(4, $run->state['seen']['fr']['day']);
        $this->assertSame([], $run->state['couriers']);
    }

    public function test_armor_and_guns_add_up(): void
    {
        $run = $this->run_(1, ['cash' => 50000]);
        $this->assertEqualsWithDelta(0.25, $run->fightOdds(), 1e-9);
        foreach (['colt' => 0.35, 'revolver' => 0.45, 'staccato' => 0.55] as $gun => $odds) {
            $this->assertTrue($run->act('gun', $gun));
            $this->assertEqualsWithDelta($odds, $run->fightOdds(), 1e-9);
        }
        $this->assertFalse($run->act('gun', 'colt'), 'no trading down');
        $this->assertTrue($run->act('armor'));
        $this->assertFalse($run->act('armor'));
        $this->assertEqualsWithDelta(0.85, $run->fightOdds(), 1e-9);
        $this->assertSame(50000 - 900 - 2500 - 6000 - 3000, $run->state['cash']);
    }

    public function test_fights_are_won_as_often_as_shown(): void
    {
        foreach (['police', 'rival'] as $type) {
            $wins = 0;
            for ($i = 0; $i < 1500; $i++) {
                $run = $this->run_($i, ['armor' => true, 'gun' => 'colt', 'encounter' => ['type' => $type, 'bribe' => 1]]);
                $run->act('solve', 'fight');
                $wins += $run->state['over'] === null ? 1 : 0;
                if ($run->state['over']) {
                    $this->assertSame(['killed', 0], [$run->state['over']['how'], $run->state['cash']]);
                }
            }
            $this->assertEqualsWithDelta(0.65, $wins / 1500, 0.05);
        }
    }

    public function test_police_and_rivals_take_only_their_own_choices(): void
    {
        $run = $this->run_(1, ['gun' => 'colt', 'encounter' => ['type' => 'rival']]);
        $run->state['cargo']['meth'] = 3;
        foreach (['bribe', 'run', 'dump', 'x'] as $no) {
            $this->assertFalse($run->act('solve', $no));
        }
        $this->assertTrue($run->act('solve', 'yield'));
        $this->assertSame([0, null, 2000], [$run->free() - 40, $run->state['gun'], $run->state['cash']]);

        $run = $this->run_(1, ['encounter' => ['type' => 'police', 'bribe' => 5000]]);
        $run->state['cargo']['meth'] = 3;
        $this->assertFalse($run->act('solve', 'yield'));
        $this->assertTrue($run->act('solve', 'bribe'), 'short of money still gets you out alive');
        $this->assertSame([1000, 0], [$run->state['cash'], $run->load()]);
    }

    public function test_every_kind_of_stop_turns_up(): void
    {
        $seen = [];
        for ($i = 0; $i < 300; $i++) {
            $run = $this->run_($i);
            $run->state['cargo']['heroin'] = 5;
            $run->act('fly', 'fr');
            $seen[$run->state['encounter']['type'] ?? 'none'] = true;
        }
        ksort($seen);
        $this->assertSame(['customs', 'none', 'police', 'rival'], array_keys($seen));
    }

    public function test_a_run_saved_before_this_update_still_works(): void
    {
        $old = array_diff_key($this->run_(1)->state, array_flip(['days', 'home', 'flat', 'stash', 'gun', 'armor', 'couriers']));
        $run = new Run($old);
        $this->assertSame('gb', $run->view()['home']);
        $this->assertTrue($run->act('fly', 'fr'));
    }

    public function test_rumours_never_overlap_for_the_same_drug_and_country(): void
    {
        for ($i = 1; $i <= 150; $i++) {
            $run = $this->run_($i);
            for ($trip = 0; $trip < 28; $trip++) {
                $run->state['encounter'] = null;
                $run->act('fly', $run->state['at'] === 'fr' ? 'gb' : 'fr');
                $last = [];
                foreach ($run->state['rumours'] as $r) {
                    $key = $r['place'].$r['good'];
                    $this->assertGreaterThan($last[$key] ?? 0, $r['start'], "seed $i");
                    $last[$key] = $r['end'];
                }
            }
        }
    }

    public function test_rumours_leave_time_to_get_there(): void
    {
        $tips = $visits = 0;
        $tour = ['fr', 'eg', 'jp', 'us', 'de', 'br', 'gb'];
        for ($i = 1; $i <= 150; $i++) {
            $run = $this->run_($i);
            for ($n = 0; $n < 30; $n++) {
                $run->state['encounter'] = null;
                if (! $run->act('fly', $tour[$n % 7])) {
                    break;
                }
                $s = $run->state;
                $lands = fn (array $r) => $s['day'] + ($r['place'] === $s['at'] ? 0 : $run->trip($r['place'], 'fly')['days']);
                foreach ($s['tips'] as $r) {
                    $this->assertLessThan($r['end'], $lands($r));
                }
                foreach ($s['heard'] as $r) {
                    $this->assertLessThanOrEqual(min($r['end'], $s['days']), $lands($r));
                }
                if ($s['day'] <= 25) {
                    $visits++;
                    $tips += count($s['tips']);
                }
            }
        }
        $this->assertGreaterThan(1.5, $tips / $visits, 'contacts should still have plenty to tell');
    }

    public function test_shortages_show_only_where_the_player_has_eyes(): void
    {
        $event = fn (string $p, string $g, string $kind, bool $real = true) => ['place' => $p, 'good' => $g, 'kind' => $kind, 'start' => 1, 'end' => 5, 'real' => $real];
        $run = $this->run_(1, ['rumours' => [
            $event('gb', 'meth', 'short'), $event('gb', 'oxy', 'glut', false), $event('fr', 'heroin', 'glut'), $event('de', 'heroin', 'short'), $event('jp', 'amph', 'short'),
        ]]);
        $run->state['seen']['fr'] = ['day' => 1, 'prices' => [], 'courier' => true];
        $run->state['seen']['de'] = ['day' => 1, 'prices' => []];
        $this->assertSame(['gb' => ['meth' => 'short'], 'fr' => ['heroin' => 'glut']], $run->view()['known']);
        $run->state['day'] = 2;
        $this->assertSame(['gb' => ['meth' => 'short']], $run->view()['known'], 'an old report says nothing about today');
    }

    public function test_the_browser_never_sees_the_secrets(): void
    {
        $view = $this->run_(5)->view();
        $this->assertArrayNotHasKey('rumours', $view);
        $this->assertArrayNotHasKey('drift', $view);
        $this->assertSame(array_keys(Rules::GOODS), array_keys($view['prices']));
        $this->assertStringNotContainsString('"real"', json_encode($view));
    }
}
