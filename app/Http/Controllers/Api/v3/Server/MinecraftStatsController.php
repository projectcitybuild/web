<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\MinecraftStats\Jobs\IncrementPlayerStatsJob;
use App\Http\Requests\Api\v3\Server\StoreMinecraftStatsRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Validator;
use Spatie\LaravelData\Optional;

class MinecraftStatsController
{
    public function store(StoreMinecraftStatsRequest $request)
    {
        // Nested array key validation is too finicky to insert above
        $players = $request->validated('players');
        $uuidValidator = Validator::make(array_keys($players), ['*' => new MinecraftUUIDRule]);
        $uuidValidator->validate();

        $jobs = [];

        foreach ($request->playerStats() as $uuid => $stats) {
            $increment = new PlayerStatIncrement(
                afkTime: $stats->afk_time instanceof Optional ? 0 : $stats->afk_time,
                blocksPlaced: $stats->blocks_placed instanceof Optional ? 0 : $stats->blocks_placed,
                blocksDestroyed: $stats->blocks_destroyed instanceof Optional ? 0 : $stats->blocks_destroyed,
                blocksTravelled: $stats->blocks_travelled instanceof Optional ? 0 : $stats->blocks_travelled,
                deaths: $stats->deaths instanceof Optional ? 0 : $stats->deaths,
                mobKills: $stats->mob_kills instanceof Optional ? 0 : $stats->mob_kills,
                playerKills: $stats->player_kills instanceof Optional ? 0 : $stats->player_kills,
            );
            if ($increment->isNonZero()) {
                $jobs[] = new IncrementPlayerStatsJob(new MinecraftUUID($uuid), $increment);
            }
        }

        Bus::bulk($jobs);
    }
}
