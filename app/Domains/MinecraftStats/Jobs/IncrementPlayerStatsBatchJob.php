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
        $idempotency->execute(
            serverId: $this->serverId,
            eventType: 'minecraft.player_stats',
            eventId: $this->eventId,
            payload: $this->payload,
            operation: function (): array {
                foreach ($this->increments as $uuid => $increment) {
                    (new IncrementPlayerStatsJob(new MinecraftUUID($uuid), $increment))->handle();
                }
                return ['processed' => count($this->increments)];
            },
        );
    }
}
