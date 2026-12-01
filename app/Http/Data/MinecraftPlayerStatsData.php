<?php

namespace App\Http\Data;

use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

#[SchemaName('MinecraftPlayerStatsData')]
final class MinecraftPlayerStatsData extends Data
{
    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $afk_time;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $blocks_placed;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $blocks_destroyed;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $blocks_travelled;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $deaths;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $mob_kills;

    /**
     * @var Optional|non-negative-int
     *
     * @format int64
     */
    public Optional|int $player_kills;

    public function __construct(
        Optional|int $afk_time,
        Optional|int $blocks_placed,
        Optional|int $blocks_destroyed,
        Optional|int $blocks_travelled,
        Optional|int $deaths,
        Optional|int $mob_kills,
        Optional|int $player_kills,
    ) {
        $this->afk_time = $afk_time;
        $this->blocks_placed = $blocks_placed;
        $this->blocks_destroyed = $blocks_destroyed;
        $this->blocks_travelled = $blocks_travelled;
        $this->deaths = $deaths;
        $this->mob_kills = $mob_kills;
        $this->player_kills = $player_kills;
    }
}
