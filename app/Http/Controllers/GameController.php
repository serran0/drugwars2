<?php

namespace App\Http\Controllers;

use App\Game\Rules;
use App\Game\Run;
use App\Models\Game;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GameController extends Controller
{
    private const COOKIE = 'redeye_player';

    public function show(Request $request): View
    {
        $game = Game::of($this->player($request))->whereNull('finished_at')->first();

        return view('game', ['boot' => [
            'rules' => Rules::forBrowser(),
            'game' => $game ? $this->present($game) : null,
            'best' => Game::best(),
            'urls' => ['start' => route('game.start'), 'act' => route('game.act'), 'name' => route('game.name')],
        ]]);
    }

    public function start(Request $request): JsonResponse
    {
        $choice = $request->validate([
            'home' => ['nullable', 'string', Rule::in(array_keys(Rules::PLACES))],
            'days' => ['nullable', 'integer', Rule::in(array_keys(Rules::PLANS))],
        ]);
        $home = $choice['home'] ?? Rules::HOME;
        $days = (int) ($choice['days'] ?? 30);
        $player = $this->player($request);
        $game = DB::transaction(function () use ($player, $home, $days) {
            Game::of($player)->whereNull('finished_at')->delete(); // one run at a time

            return Game::create(['player' => $player, 'plan' => $days, 'state' => Run::start($home, $days)->state, 'rev' => 1, 'day' => 1]);
        });

        return response()->json(['game' => $this->present($game)]);
    }

    public function act(Request $request): JsonResponse
    {
        $move = $request->validate([
            'action' => 'required|string|max:10',
            'id' => 'nullable|string|max:10',
            'amount' => 'nullable|integer|min:1|max:1000000000',
            'rev' => 'required|integer',
        ]);
        $player = $this->player($request);

        return DB::transaction(function () use ($move, $player) {
            // The lock and the revision make a double click or a second tab harmless
            $game = Game::of($player)->whereNull('finished_at')->lockForUpdate()->first();
            if (! $game) {
                return response()->json(['message' => 'This run is over. Start a new one.', 'game' => null], 409);
            }
            if ($game->rev !== (int) $move['rev']) {
                return response()->json(['message' => 'The game moved on in another tab.', 'game' => $this->present($game)], 409);
            }
            $run = new Run($game->state);
            if (! $run->act($move['action'], $move['id'] ?? null, (int) ($move['amount'] ?? 0))) {
                return response()->json(['message' => 'You can’t do that now.', 'game' => $this->present($game)], 422);
            }
            $over = $run->state['over'];
            $game->fill(['state' => $run->state, 'rev' => $game->rev + 1, 'day' => $run->state['day']]);
            if ($over) {
                $game->fill(['score' => $over['score'], 'outcome' => $over['how'], 'finished_at' => now()]);
            }
            $game->save();

            return response()->json(['game' => $this->present($game)] + ($over ? ['best' => Game::best()] : []));
        });
    }

    /** Sign the latest finished run, once */
    public function name(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN][\pL\pN .\'-]*$/u']]);
        $game = Game::of($this->player($request))->whereNotNull('finished_at')->first();
        if (! $game || $game->name !== null) {
            return response()->json(['message' => 'There is no unsigned run.', 'best' => Game::best()], 409);
        }
        $game->update($data);

        return response()->json(['best' => Game::best()]);
    }

    private function present(Game $game): array
    {
        return ['rev' => $game->rev] + (new Run($game->state))->view();
    }

    /** Players have no account: a long-lived encrypted cookie says whose game it is. Only its hash is stored. */
    private function player(Request $request): string
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) !== 40) {
            $token = Str::random(40);
        }
        Cookie::queue(Cookie::make(self::COOKIE, $token, 60 * 24 * 365, secure: $request->isSecure()));

        return hash('sha256', $token);
    }
}
