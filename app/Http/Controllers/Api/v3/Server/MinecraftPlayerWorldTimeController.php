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
use RuntimeException;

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

            $worldTimeIncrements = [];

            foreach ($validated['increments'] as $increment) {
                $playerUuid = (new MinecraftUUID($increment['player_uuid']))->trimmed();
                $player = $players->get($playerUuid);
                $worldUuid = strtolower($increment['world_uuid']);
                $pairKey = $player->id.':'.$worldUuid;
                $worldTimeIncrements[$pairKey] ??= [
                    'player_id' => $player->id,
                    'world_uuid' => $worldUuid,
                    'creative_time' => 0,
                    'survival_time' => 0,
                    'adventure_time' => 0,
                    'spectator_time' => 0,
                ];
                $counter = "{$increment['game_mode']}_time";
                $worldTimeIncrements[$pairKey][$counter] += (int) $increment['duration_seconds'];
            }

            $worldTimeTable = (new MinecraftPlayerWorldTime)->getTable();

            DB::table($worldTimeTable)->insertOrIgnore(array_map(
                fn (array $increment): array => [
                    'player_id' => $increment['player_id'],
                    'world_uuid' => $increment['world_uuid'],
                ],
                array_values($worldTimeIncrements),
            ));

            $worldTimesByPair = MinecraftPlayerWorldTime::query()
                ->where(function ($query) use ($worldTimeIncrements): void {
                    foreach ($worldTimeIncrements as $increment) {
                        $query->orWhere(fn ($query) => $query
                            ->where('player_id', $increment['player_id'])
                            ->where('world_uuid', $increment['world_uuid']));
                    }
                })
                ->get(['id', 'player_id', 'world_uuid'])
                ->keyBy(fn (MinecraftPlayerWorldTime $worldTime): string => $worldTime->player_id.':'.$worldTime->world_uuid);

            if ($worldTimesByPair->count() !== count($worldTimeIncrements)) {
                throw new RuntimeException('Unable to load player world-time records after inserting them.');
            }

            $incrementsByCounter = [];

            foreach ($worldTimeIncrements as $pairKey => $increment) {
                $worldTimeId = $worldTimesByPair->get($pairKey)->id;

                foreach (['creative_time', 'survival_time', 'adventure_time', 'spectator_time'] as $counter) {
                    if ($increment[$counter] > 0) {
                        $incrementsByCounter[$counter][$worldTimeId] = $increment[$counter];
                    }
                }
            }

            $updates = [];
            $bindings = [];

            foreach ($incrementsByCounter as $counter => $increments) {
                $cases = [];

                foreach ($increments as $worldTimeId => $duration) {
                    $cases[] = 'WHEN ? THEN ?';
                    $bindings[] = $worldTimeId;
                    $bindings[] = $duration;
                }

                $updates[] = "{$counter} = {$counter} + CASE id ".implode(' ', $cases).' ELSE 0 END';
            }

            $worldTimeIds = $worldTimesByPair->pluck('id')->all();
            $bindings = [...$bindings, ...$worldTimeIds];

            DB::update(
                "UPDATE {$worldTimeTable} SET ".implode(', ', $updates)
                    .' WHERE id IN ('.implode(', ', array_fill(0, count($worldTimeIds), '?')).')',
                $bindings,
            );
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
