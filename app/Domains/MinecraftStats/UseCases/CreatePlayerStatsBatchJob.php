<?php

namespace App\Domains\MinecraftStats\UseCases;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\MinecraftStats\Jobs\IncrementPlayerStatsBatchJob;
use App\Http\Data\MinecraftPlayerStatsData;
use Spatie\LaravelData\Optional;

final class CreatePlayerStatsBatchJob
{
    /**
     * @param  array<string, mixed>  $players  Validated request players, keyed by UUID.
     * @param  array<string, MinecraftPlayerStatsData>  $playerStats
     */
    public function execute(
        int $serverId,
        string $eventId,
        array $players,
        array $playerStats,
    ): IncrementPlayerStatsBatchJob {
        $increments = [];
        foreach ($playerStats as $uuid => $stats) {
            $increment = new PlayerStatIncrement(
                afkTime: $this->orZero($stats->afk_time),
                blocksPlaced: $this->orZero($stats->blocks_placed),
                blocksDestroyed: $this->orZero($stats->blocks_destroyed),
                blocksTravelled: $this->orZero($stats->blocks_travelled),
                deaths: $this->orZero($stats->deaths),
                mobKills: $this->orZero($stats->mob_kills),
                playerKills: $this->orZero($stats->player_kills),
            );

            if ($increment->isNonZero()) {
                $increments[(new MinecraftUUID($uuid))->trimmed()] = $increment;
            }
        }

        return new IncrementPlayerStatsBatchJob(
            serverId: $serverId,
            eventId: $eventId,
            payload: ['players' => $players],
            increments: collect($increments)->sortKeys()->all(),
        );
    }

    private function orZero(int|Optional $value): int
    {
        return $value instanceof Optional ? 0 : $value;
    }
}
