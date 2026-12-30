<?php

use App\Http\Controllers\GameController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GameController::class, 'show'])->name('game');

Route::middleware('throttle:300,1')->group(function () {
    Route::post('/game', [GameController::class, 'start'])->name('game.start');
    Route::post('/game/act', [GameController::class, 'act'])->name('game.act');
    Route::post('/game/name', [GameController::class, 'name'])->name('game.name');
});
