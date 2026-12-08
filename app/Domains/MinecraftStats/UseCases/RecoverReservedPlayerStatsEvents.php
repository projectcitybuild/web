<?php

namespace App\Domains\MinecraftStats\UseCases;

use App\Domains\MinecraftStats\Jobs\IncrementPlayerStatsBatchJob;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use Illuminate\Support\Facades\Bus;

final class RecoverReservedPlayerStatsEvents
{
    public function __construct(
        private readonly ServerEventIdempotency $serverEventIdempotency,
    ) {}

    public function execute(): void
    {
        $this->serverEventIdempotency->recoverStaleReservations(
            eventType: 'minecraft.player_stats',
            process: function (object $receipt): void {
                $payload = json_decode($receipt->processing_payload, true, flags: JSON_THROW_ON_ERROR);
                Bus::dispatch(IncrementPlayerStatsBatchJob::fromReservedPayload(
                    serverId: (int) $receipt->server_id,
                    eventId: $receipt->event_id,
                    payload: $payload,
                ));
            },
        );
    }
}
