<?php

namespace Tests\Unit;

use App\Game\Rules;
use App\Game\Run;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class RunTest extends TestCase
{
    private function run_(int $seed, array $set = []): Run
    {
        $dice = new Randomizer(new Mt19937($seed));

        return new Run(array_replace(Run::start($dice)->state, $set), $dice);
    }

    /** A sensible player: buys what is cheap here, flies to the nearest place where it is dear. */
    private function play(int $seed): Run
    {
        $run = $this->run_($seed);
        for ($i = 0; $i < 200 && ! $run->state['over']; $i++) {
            $s = $run->state;
            if ($s['encounter']) {
                $run->act('solve', $s['cash'] >= $s['encounter']['bribe'] ? 'bribe' : 'dump');
                $this->assertSane($run);

                continue;
            }
            $price = $s['prices'][$s['at']];
            foreach (Rules::GOODS as $g => $good) {
                if ($price[$g] && $s['cargo'][$g] && ($s['day'] >= 29 || $price[$g] > $good['base'])) {
                    $run->act('sell', $g, $s['cargo'][$g]);
                }
            }
            $run->act('repay', null, min($run->state['cash'], $run->state['debt']) * (int) ($run->state['cash'] > 2 * $run->state['debt']));
            $run->act('bags');
            $run->act('fixer');
            if ($run->state['day'] >= 29) {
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
        $this->assertLessThanOrEqual(Rules::DAYS, $s['day']);
        $this->assertTrue($s['heat'] >= 0 && $s['heat'] <= 100);
    }

    public function test_hundreds_of_full_runs_stay_sane_and_end(): void
    {
        $scores = [];
        for ($i = 1; $i <= 300; $i++) {
            $run = $this->play($i);
            $this->assertNotNull($run->state['over']);
            $scores[] = $run->state['over']['score'];
        }
        sort($scores);
        if (getenv('SHOW_SCORES')) {
            fwrite(STDERR, "\nscores p10/p50/p90/max: {$scores[30]} {$scores[150]} {$scores[270]} {$scores[299]}\n");
        }
    }

    public function test_the_same_dice_give_the_same_run(): void
    {
        $this->assertSame($this->play(7)->state, $this->play(7)->state);
    }

    public function test_there_are_thirty_countries_with_a_lender_at_home(): void
    {
        $this->assertCount(30, Rules::PLACES);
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

    public function test_the_browser_never_sees_the_secrets(): void
    {
        $view = $this->run_(5)->view();
        $this->assertArrayNotHasKey('rumours', $view);
        $this->assertArrayNotHasKey('drift', $view);
        $this->assertSame(array_keys(Rules::GOODS), array_keys($view['prices']));
        $this->assertStringNotContainsString('"real"', json_encode($view));
    }
}
