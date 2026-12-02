<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Http\Middleware\RequireServerToken;
use App\Http\Requests\Api\v3\Server\StoreMinecraftPlayerWorldTimesRequest;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerWorldTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MinecraftPlayerWorldTimeController
{
    public function store(
        StoreMinecraftPlayerWorldTimesRequest $request,
        ServerEventIdempotency $idempotency,
    ) {
        $validated = $request->validated();

        $applyIncrements = function () use ($validated): void {
            $playerUuids = collect($validated['increments'])
                ->map(fn (array $increment) => (new MinecraftUUID($increment['player_uuid']))->trimmed())
                ->unique()
                ->values();
            $players = MinecraftPlayer::query()
                ->whereIn('uuid', $playerUuids)
                ->get()
                ->keyBy('uuid');

            if ($playerUuids->diff($players->keys())->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'increments' => ['One or more player UUIDs do not exist.'],
                ]);
            }

            $playerIds = collect($validated['increments'])
                ->map(fn (array $increment) => $players->get(
                    (new MinecraftUUID($increment['player_uuid']))->trimmed()
                )->id)
                ->unique()
                ->sort()
                ->values();

            MinecraftPlayer::query()
                ->whereIn('id', $playerIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            foreach ($validated['increments'] as $increment) {
                $playerUuid = (new MinecraftUUID($increment['player_uuid']))->trimmed();
                $player = $players->get($playerUuid);
                $worldUuid = strtolower($increment['world_uuid']);
                $worldTime = MinecraftPlayerWorldTime::query()->firstOrCreate([
                    'player_id' => $player->id,
                    'world_uuid' => $worldUuid,
                ]);
                $counter = "{$increment['game_mode']}_time";
                $worldTime->increment($counter, (int) $increment['duration_seconds']);
            }
        };

        return $idempotency->execute(
            serverId: (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE),
            eventType: 'minecraft.player_world_time',
            eventId: $request->validated('event_id'),
            payload: ['increments' => $validated['increments']],
            operation: function () use ($applyIncrements) {
                DB::transaction($applyIncrements);

                return response()->json([], 204);
            },
        );
    }
}
