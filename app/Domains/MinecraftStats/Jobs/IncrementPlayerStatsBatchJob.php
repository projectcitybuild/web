<?php

namespace App\Domains\MinecraftStats\Jobs;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Models\MinecraftPlayer;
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
                $minecraftUuids = [];
                foreach (array_keys($this->increments) as $uuid) {
                    $minecraftUuids[$uuid] = new MinecraftUUID($uuid);
                }

                $players = MinecraftPlayer::query()
                    ->whereIn('uuid', array_map(fn (MinecraftUUID $uuid) => $uuid->trimmed(), $minecraftUuids))
                    ->get()
                    ->keyBy('uuid');

                foreach ($this->increments as $uuid => $increment) {
                    $minecraftUuid = $minecraftUuids[$uuid];
                    $player = $players->get($minecraftUuid->trimmed())
                        ?? MinecraftPlayer::firstOrCreate($minecraftUuid);

                    $this->applyIncrement($player, $increment);
                }

                return [];
            },
        );
    }

    private function applyIncrement(MinecraftPlayer $player, PlayerStatIncrement $increment): void
    {
        // Note: increment() for built-in atomic safety
        $player->increment('afk_time', $increment->afkTime);
        $player->increment('blocks_placed', $increment->blocksPlaced);
        $player->increment('blocks_destroyed', $increment->blocksDestroyed);
        $player->increment('blocks_travelled', $increment->blocksTravelled);
        $player->increment('deaths', $increment->deaths);
        $player->increment('mob_kills', $increment->mobKills);
        $player->increment('player_kills', $increment->playerKills);
        $player->save();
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
