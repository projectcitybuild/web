<?php

namespace App\Http\Controllers\Api\v3\Bans;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\Bans\Data\CreatePlayerBan;
use App\Domains\Bans\Data\UnbanType;
use App\Domains\Bans\Data\UpdatePlayerBan;
use App\Domains\Bans\Services\PlayerBanService;
use App\Domains\Bans\Services\ServerBanStateService;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Http\Controllers\ApiController;
use App\Http\Data\MinecraftPlayerBanData;
use App\Http\Middleware\RequireServerToken;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class PlayerBanController extends ApiController
{
    public function __construct(
        private readonly PlayerBanService $playerBanService,
        private readonly ServerEventIdempotency $serverEventIdempotency,
        private readonly ServerBanStateService $serverBanStateService,
    ) {}

    public function store(Request $request)
    {
        $event = $request->validate([
            'event_id' => ['required', 'uuid'],
            'event_type' => ['required', Rule::in(['ban.create', 'ban.unban'])],
            'payload' => ['required', 'array'],
        ]);
        $eventType = $event['event_type'];
        $payloadRules = $eventType === 'ban.create' ? $this->storeRules() : $this->unbanRules();
        $payload = Validator::make($event['payload'], $payloadRules)->validate();
        $versioned = array_key_exists('state_version', $payload);
        $serverId = (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE);

        if (! in_array($eventType, ['ban.create', 'ban.unban'], true)) {
            throw new \InvalidArgumentException("Invalid event type: $eventType.");
        }
        $isBan = $eventType === 'ban.create';

        return $this->serverEventIdempotency->execute(
            serverId: $serverId,
            eventType: $eventType,
            eventId: $event['event_id'],
            payload: $event['payload'],
            operation: fn (): array => $this->serverBanStateService->apply(
                serverId: $serverId,
                bannedUuid: $payload['banned_uuid'],
                stateVersion: (int) ($payload['state_version'] ?? 0),
                isBanned: $isBan,
                eventType: $eventType,
                payload: $payload,
                versioned: $versioned,
                operation: fn (): array => $isBan
                    ? $this->storeBan($payload)
                    : $this->unbanBan($payload),
            ),
        );
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    private function storeRules(): array
    {
        return [
            'banned_uuid' => ['required', new MinecraftUUIDRule],
            'banned_alias' => ['required', 'string'],
            'banner_uuid' => ['nullable', new MinecraftUUIDRule],
            'banner_alias' => ['nullable', 'string'],
            'reason' => 'required',
            'additional_info' => 'nullable',
            'expires_at' => ['nullable', 'date'],
            'created_at' => ['nullable', 'date'],
            'unbanned_at' => ['nullable', 'date'],
            'unbanner_uuid' => ['nullable', new MinecraftUUIDRule],
            'unbanner_alias' => ['nullable', 'string'],
            'unban_type' => ['nullable', Rule::in(UnbanType::values())],
            'state_version' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    private function unbanRules(): array
    {
        return [
            'banned_uuid' => ['required', new MinecraftUUIDRule],
            'banned_alias' => ['required', 'string'],
            'unbanned_at' => ['required', 'date'],
            'unbanner_uuid' => ['nullable', new MinecraftUUIDRule],
            'unbanner_alias' => ['nullable', 'string'],
            'state_version' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function storeBan(array $data): array
    {
        $validated = collect($data);

        return MinecraftPlayerBanData::fromModel($this->playerBanService->storeFromServerEvent(
            new CreatePlayerBan(
                bannedUuid: new MinecraftUUID($validated->get('banned_uuid')),
                bannedAlias: $validated->get('banned_alias'),
                bannerUuid: optional($validated->get('banner_uuid'), fn ($it) => new MinecraftUUID($it)),
                bannerAlias: $validated->get('banner_alias'),
                reason: $validated->get('reason'),
                additionalInfo: $validated->get('additional_info'),
                expiresAt: optional($validated->get('expires_at'), fn ($it) => Carbon::parse($it)),
                createdAt: optional($validated->get('created_at'), fn ($it) => Carbon::parse($it)) ?? now(),
                unbannedAt: optional($validated->get('unbanned_at'), fn ($it) => Carbon::parse($it)),
                unbannerUuid: optional($validated->get('unbanner_uuid'), fn ($it) => new MinecraftUUID($it)),
                unbannerAlias: $validated->get('unbanner_alias'),
            ),
        ))->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function unbanBan(array $data): array
    {
        $validated = collect($data);
        $ban = $this->playerBanService->unbanByUuid(
            bannedUuid: new MinecraftUUID($validated->get('banned_uuid')),
            bannedAlias: $validated->get('banned_alias'),
            unbannerUuid: optional($validated->get('unbanner_uuid'), fn ($it) => new MinecraftUUID($it)),
            unbannerAlias: $validated->get('unbanner_alias'),
            unbannedAt: Carbon::parse($validated->get('unbanned_at')),
        );

        return $ban === null ? [] : MinecraftPlayerBanData::fromModel($ban)->toArray();
    }

    #[OpenApiResponse(status: 200, type: MinecraftPlayerBanData::class)]
    public function update(Request $request, int $banId)
    {
        $validated = collect($request->validate([
            'banned_uuid' => ['required', new MinecraftUUIDRule],
            'banned_alias' => ['required', 'string'],
            'banner_uuid' => ['nullable', new MinecraftUUIDRule],
            'banner_alias' => ['nullable', 'string'],
            'reason' => 'required',
            'additional_info' => 'nullable',
            'expires_at' => ['nullable', 'date'],
            'created_at' => ['required', 'date'],
            'unbanned_at' => ['nullable', 'date'],
            'unbanner_uuid' => ['nullable', new MinecraftUUIDRule],
            'unbanner_alias' => ['nullable', 'string'],
            'unban_type' => ['nullable', Rule::in(UnbanType::values())],
        ]));

        return MinecraftPlayerBanData::fromModel($this->playerBanService->update(
            new UpdatePlayerBan(
                id: $banId,
                bannedUuid: new MinecraftUUID($validated->get('banned_uuid')),
                bannedAlias: $validated->get('banned_alias'),
                bannerUuid: optional($validated->get('banner_uuid'), fn ($it) => new MinecraftUUID($it)),
                bannerAlias: $validated->get('banner_alias'),
                reason: $validated->get('reason'),
                additionalInfo: $validated->get('additional_info'),
                expiresAt: optional($validated->get('expires_at'), fn ($it) => Carbon::parse($it)),
                createdAt: Carbon::parse($validated->get('created_at')),
                unbannedAt: optional($validated->get('unbanned_at'), fn ($it) => Carbon::parse($it)),
                unbannerUuid: optional($validated->get('unbanner_uuid'), fn ($it) => new MinecraftUUID($it)),
                unbannerAlias: $validated->get('unbanner_alias'),
                unbanType: optional($validated->get('unban_type'), fn ($it) => UnbanType::from($it)),
            ),
        ))->toArray();
    }

    public function delete(Request $request, int $banId)
    {
        $this->playerBanService->delete(id: $banId);

        return response()->json([]);
    }
}
