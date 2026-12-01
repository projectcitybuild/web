<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Http\Controllers\ApiController;
use App\Http\Middleware\RequireServerToken;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftVote;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class MinecraftVoteController extends ApiController
{
    #[BodyParameter(name: 'timestamp', type: 'int', format: 'int64')]
    public function store(Request $request, ServerEventIdempotency $idempotency): JsonResponse
    {
        $envelope = $request->validate([
            'event_id' => ['required', 'uuid'],
            'event_type' => ['required', 'string', 'in:minecraft.vote'],
            'payload' => ['required', 'array'],
        ]);
        $validated = validator($envelope['payload'], [
            'player_uuid' => ['required', new MinecraftUUIDRule],
            'username' => ['sometimes', 'nullable', 'string', 'max:191'],
            'service_name' => ['required', 'string', 'max:191'],
            'address' => ['required', 'string', 'max:191'],
            'timestamp' => ['required', 'integer', 'min:0', 'max:253402300799999'],
            'additional_data' => ['sometimes', 'nullable', 'string', 'max:65535'],
        ])->validate();

        $serverId = (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE);

        return $idempotency->execute(
            serverId: $serverId,
            eventType: 'minecraft.vote',
            eventId: $envelope['event_id'],
            payload: $validated,
            operation: function () use ($validated, $envelope): JsonResponse {
                $player = MinecraftPlayer::firstOrCreate(
                    uuid: new MinecraftUUID($validated['player_uuid']),
                    alias: $validated['username'] ?? null,
                );

                $vote = MinecraftVote::firstOrCreate(
                    ['event_id' => $envelope['event_id']],
                    [
                        'player_id' => $player->id,
                        'service_name' => $validated['service_name'],
                        'address' => $validated['address'],
                        'source_timestamp' => $validated['timestamp'],
                        'voted_at' => Carbon::createFromTimestampMs((int) $validated['timestamp'], 'UTC'),
                        'additional_data' => $validated['additional_data'] ?? null,
                    ],
                );

                return response()->json(['id' => $vote->id], $vote->wasRecentlyCreated ? 201 : 200);
            },
        );
    }
}
