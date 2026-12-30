<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $guarded = [];

    protected $hidden = ['state', 'player'];

    protected function casts(): array
    {
        return ['state' => 'array', 'finished_at' => 'datetime', 'score' => 'integer', 'rev' => 'integer', 'day' => 'integer'];
    }

    public function scopeOf(Builder $query, string $player): void
    {
        $query->where('player', $player)->latest('id');
    }

    /** The shared high-score table */
    public static function best(int $limit = 8): array
    {
        return static::query()->whereNotNull('finished_at')->orderByDesc('score')->orderBy('id')->limit($limit)
            ->get(['name', 'score', 'day', 'outcome'])->toArray();
    }
}
