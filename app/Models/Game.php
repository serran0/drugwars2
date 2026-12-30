<?php

namespace App\Models;

use App\Game\Rules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $guarded = [];

    protected $hidden = ['state', 'player'];

    protected function casts(): array
    {
        return ['state' => 'array', 'finished_at' => 'datetime', 'score' => 'integer', 'rev' => 'integer', 'day' => 'integer', 'plan' => 'integer'];
    }

    public function scopeOf(Builder $query, string $player): void
    {
        $query->where('player', $player)->latest('id');
    }

    /** The shared high-score tables, one per run length: [30 => [...], 90 => [...]] */
    public static function best(int $limit = 8): array
    {
        $table = fn (int $plan) => static::query()->where('plan', $plan)->whereNotNull('finished_at')->orderByDesc('score')->orderBy('id')->limit($limit)
            ->get(['name', 'score', 'day', 'outcome'])->toArray();

        return array_combine(array_keys(Rules::PLANS), array_map($table, array_keys(Rules::PLANS)));
    }
}
