<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\MinecraftStats\UseCases\CreatePlayerStatsBatchJob;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Http\Middleware\RequireServerToken;
use App\Http\Requests\Api\v3\Server\StoreMinecraftStatsRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Validator;

class MinecraftStatsController
{
    public function __construct(
        private readonly ServerEventIdempotency $idempotency,
    ) {}

    public function store(StoreMinecraftStatsRequest $request, CreatePlayerStatsBatchJob $createPlayerStatsBatchJob)
    {
        $players = $request->validated('players');

        // Nested array key validation is too finicky to insert above
        $uuidValidator = Validator::make(array_keys($players), ['*' => new MinecraftUUIDRule]);
        $uuidValidator->validate();

        $job = $createPlayerStatsBatchJob->execute(
            serverId: (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE),
            eventId: $request->validated('event_id'),
            players: $players,
            playerStats: $request->playerStats(),
        );
        $duplicate = $this->idempotency->reserve(
            serverId: $job->serverId,
            eventType: 'minecraft.player_stats',
            eventId: $job->eventId,
            payload: $job->payload,
        );

        if ($duplicate !== null) {
            return $duplicate;
        }

        Bus::dispatch($job);

        return response()->json([]);
    }
}
