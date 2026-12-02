<?php

namespace App\Domains\MinecraftStats\Jobs;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IncrementPlayerStatsBatchJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, PlayerStatIncrement>  $increments
     */
    public function __construct(
        public int $serverId,
        public string $eventId,
        public array $payload,
        public array $increments,
    ) {}

    public function handle(ServerEventIdempotency $idempotency): void
    {
        $idempotency->executeReserved(
            serverId: $this->serverId,
            eventType: 'minecraft.player_stats',
            eventId: $this->eventId,
            payload: $this->payload,
            operation: function (): array {
                foreach ($this->increments as $uuid => $increment) {
                    (new IncrementPlayerStatsJob(new MinecraftUUID($uuid), $increment))->handle();
                }

                return [];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromReservedPayload(
        int $serverId,
        string $eventId,
        array $payload,
    ): self {
        $increments = [];

        foreach ($payload['players'] ?? [] as $uuid => $stats) {
            $increments[(new MinecraftUUID($uuid))->trimmed()] = new PlayerStatIncrement(
                afkTime: (int) ($stats['afk_time'] ?? 0),
                blocksPlaced: (int) ($stats['blocks_placed'] ?? 0),
                blocksDestroyed: (int) ($stats['blocks_destroyed'] ?? 0),
                blocksTravelled: (int) ($stats['blocks_travelled'] ?? 0),
                deaths: (int) ($stats['deaths'] ?? 0),
                mobKills: (int) ($stats['mob_kills'] ?? 0),
                playerKills: (int) ($stats['player_kills'] ?? 0),
            );
        }

        return new self($serverId, $eventId, $payload, $increments);
    }
}
