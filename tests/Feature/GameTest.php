<?php

namespace Tests\Feature;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameTest extends TestCase
{
    use RefreshDatabase;

    private const PLAYER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials()->withCookie('redeye_player', self::PLAYER);
    }

    private function act(string $action, array $more = [], int $rev = 1)
    {
        return $this->postJson('/game/act', ['action' => $action, 'rev' => $rev] + $more);
    }

    public function test_a_run_is_saved_and_comes_back(): void
    {
        $this->get('/')->assertOk()->assertSee('Redeye');
        $this->postJson('/game')->assertOk()->assertJsonPath('game.day', 1)->assertJsonMissingPath('game.rumours');
        $this->act('borrow', ['amount' => 500])->assertOk()->assertJsonPath('game.cash', 2500)->assertJsonPath('game.rev', 2);
        $this->get('/')->assertOk()->assertViewHas('boot', fn (array $boot) => $boot['game']['cash'] === 2500);
    }

    public function test_a_stale_tab_or_a_double_click_does_nothing(): void
    {
        $this->postJson('/game');
        $this->act('borrow', ['amount' => 500])->assertOk();
        $this->act('borrow', ['amount' => 500])->assertStatus(409)->assertJsonPath('game.cash', 2500);
    }

    public function test_bad_input_is_refused(): void
    {
        $this->act('leave')->assertStatus(409);
        $this->postJson('/game');
        $this->act('buy', ['id' => 'tramadol', 'amount' => -1])->assertStatus(422);
        $this->act('buy', ['id' => 'tramadol', 'amount' => 999])->assertStatus(422)->assertJsonPath('game.cash', 2000);
        $this->act('repay', ['amount' => ['x']])->assertStatus(422);
    }

    public function test_a_finished_run_can_be_signed_once(): void
    {
        $this->postJson('/game');
        $this->act('leave')->assertOk()->assertJsonPath('game.over.score', -3000);
        $this->postJson('/game/name', ['name' => '<b>x</b>'])->assertStatus(422);
        $this->postJson('/game/name', ['name' => 'Åsa'])->assertOk()->assertJsonPath('best.30.0.name', 'Åsa')->assertJsonPath('best.90', []);
        $this->postJson('/game/name', ['name' => 'Someone'])->assertStatus(409);
        $this->assertDatabaseHas('games', ['name' => 'Åsa', 'score' => -3000, 'outcome' => 'left']);
    }

    public function test_home_is_chosen_at_the_start(): void
    {
        $this->postJson('/game', ['home' => 'atlantis'])->assertStatus(422);
        $this->postJson('/game', ['home' => 'jp'])->assertOk()->assertJsonPath('game.home', 'jp')->assertJsonPath('game.at', 'jp');
    }

    public function test_each_run_length_has_its_own_high_scores(): void
    {
        $this->postJson('/game', ['days' => 60])->assertStatus(422);
        $this->postJson('/game', ['days' => 90])->assertOk()->assertJsonPath('game.days', 90);
        $this->act('leave')->assertOk()->assertJsonCount(1, 'best.90')->assertJsonCount(0, 'best.30');
        $this->postJson('/game')->assertOk()->assertJsonPath('game.days', 30);
        $this->act('leave')->assertOk()->assertJsonCount(1, 'best.90')->assertJsonCount(1, 'best.30');
    }

    public function test_players_cannot_reach_each_others_runs(): void
    {
        $this->postJson('/game');
        $this->withCookie('redeye_player', str_repeat('b', 40));
        $this->act('borrow', ['amount' => 500])->assertStatus(409)->assertJsonPath('game', null);
        $this->postJson('/game')->assertOk();
        $this->assertSame(2, Game::count());
    }
}
