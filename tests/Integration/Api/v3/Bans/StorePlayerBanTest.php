<?php

namespace Tests\Integration\Api\v2\Bans\StorePlayerBanTest;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\Bans\Data\CreatePlayerBan;
use App\Domains\Bans\Data\UnbanType;
use App\Domains\Bans\Data\UpdatePlayerBan;
use App\Domains\Bans\Services\PlayerBanService;
use App\Domains\MinecraftEventBus\Events\MinecraftUuidBanned;
use App\Models\GamePlayerBan;
use App\Models\MinecraftPlayer;
use App\Models\ServerToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\ApiBanRequests;

uses(ApiBanRequests::class);

beforeEach(function () {
    Event::fake();
});

it('dispatches ban notifications only after the transaction commits', function () {
    $ban = GamePlayerBan::factory()->make();

    DB::beginTransaction();
    MinecraftUuidBanned::dispatch($ban);
    Event::assertNotDispatched(MinecraftUuidBanned::class);
    DB::commit();

    Event::assertDispatched(MinecraftUuidBanned::class);
});

it('does not dispatch ban notifications when the transaction rolls back', function () {
    $ban = GamePlayerBan::factory()->make();

    DB::beginTransaction();
    MinecraftUuidBanned::dispatch($ban);
    Event::assertNotDispatched(MinecraftUuidBanned::class);
    DB::rollBack();

    Event::assertNotDispatched(MinecraftUuidBanned::class);
});

describe('validation', function () {
    it('requires an event envelope', function () {
        $this->withServerToken()
            ->postJson('http://api.localhost/v3/bans/uuid', [
                'banned_uuid' => fake()->uuid(),
                'banned_alias' => fake()->userName(),
                'reason' => fake()->text(),
            ])
            ->assertInvalid(['event_id', 'event_type', 'payload']);
    });

    it('fails when fields missing', function () {
        $this->postBan(['unexpected' => 'value'])->assertInvalid([
            'banned_uuid',
            'banned_alias',
            'reason',
        ]);
    });

    it('fails when invalid UUID is given', function () {
        $this->postBan([
            'banned_uuid' => 'not-a-uuid',
            'banned_alias' => fake()->userName(),
            'reason' => fake()->text(),
        ])->assertInvalid(['banned_uuid']);
    });

    it('fails when expires_at is not a date', function () {
        $this->postBan([
            'banned_uuid' => fake()->uuid(),
            'banned_alias' => fake()->userName(),
            'reason' => fake()->text(),
            'expires_at' => 'not-a-date',
        ])->assertInvalid(['expires_at']);
    });

    it('fails when created_at is not a date', function () {
        $this->postBan([
            'banned_uuid' => fake()->uuid(),
            'banned_alias' => fake()->userName(),
            'reason' => fake()->text(),
            'created_at' => 'not-a-date',
        ])->assertInvalid(['created_at']);
    });

    it('fails when an invalid unban_type is given', function () {
        $this->postBan([
            'banned_uuid' => fake()->uuid(),
            'banned_alias' => fake()->userName(),
            'reason' => fake()->text(),
            'unban_type' => 'not-a-date',
        ])->assertInvalid(['unban_type']);
    });
});

it('returns conflict when player is already banned', function () {
    $player = MinecraftPlayer::factory()->create();
    GamePlayerBan::factory()->bannedPlayer($player)->create();

    $this->postBan([
        'banned_uuid' => $player->uuid,
        'banned_alias' => $player->alias,
        'reason' => fake()->text(),
    ])->assertConflict();
});

it('creates ban with existing players', function () {
    $banned = MinecraftPlayer::factory()->create();
    $banner = MinecraftPlayer::factory()->create();

    $this->postBan([
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'banner_uuid' => $banner->uuid,
        'banner_alias' => $banner->alias,
        'reason' => 'test',
    ])->assertSuccessful();

    $this->assertDatabaseHas(GamePlayerBan::tableName(), [
        'banned_player_id' => $banned->id,
        'banner_player_id' => $banner->id,
        'reason' => 'test',
    ]);
});

it('allows anonymous bans when banner is null', function () {
    $banned = MinecraftPlayer::factory()->create();

    $this->postBan([
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => fake()->text(),
    ])->assertSuccessful();

    $this->assertDatabaseHas(GamePlayerBan::tableName(), [
        'banned_player_id' => $banned->id,
        'banner_player_id' => null,
    ]);
});

it('creates the banned player when they do not exist', function () {
    $banned = MinecraftPlayer::factory()->make();

    $this->postBan([
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => fake()->text(),
    ])->assertSuccessful();

    $this->assertDatabaseHas(MinecraftPlayer::tableName(), [
        'uuid' => $banned->uuid,
        'alias' => $banned->alias,
    ]);
});

it('creates the banner player when they do not exist', function () {
    $banned = MinecraftPlayer::factory()->create();
    $banner = MinecraftPlayer::factory()->make();

    $this->postBan([
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'banner_uuid' => $banner->uuid,
        'banner_alias' => $banner->alias,
        'reason' => fake()->text(),
    ])->assertSuccessful();

    $this->assertDatabaseHas(MinecraftPlayer::tableName(), [
        'uuid' => $banner->uuid,
        'alias' => $banner->alias,
    ]);
});

it('returns the canonical ban for a repeated event and rejects payload conflicts', function () {
    $serverToken = ServerToken::factory()->create();
    $eventId = Str::uuid()->toString();
    $payload = [
        'banned_uuid' => fake()->uuid(),
        'banned_alias' => fake()->userName(),
        'reason' => 'event idempotency test',
    ];
    $event = [
        'event_id' => $eventId,
        'event_type' => 'ban.create',
        'payload' => $payload,
    ];

    $created = $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/bans/uuid', $event)
        ->assertOk();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/bans/uuid', $event)
        ->assertOk()
        ->assertJsonPath('id', $created->json('id'));

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/bans/uuid', [
            ...$event,
            'payload' => [...$payload, 'reason' => 'different payload'],
        ])
        ->assertConflict();

    $this->assertDatabaseCount(GamePlayerBan::tableName(), 1);
    $this->assertDatabaseCount('server_event_receipts', 1);
});

it('rejects delayed ban versions after an unban', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $banPayload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => 'version one ban',
        'state_version' => 1,
        'created_at' => now()->toIso8601String(),
    ];

    $this->postBanState($serverToken, 'ban.create', $banPayload)->assertOk()
        ->assertJsonPath('status', 'applied')
        ->assertJsonPath('state_version', 1);

    $unbanPayload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'unbanned_at' => now()->addSecond()->toIso8601String(),
        'state_version' => 2,
    ];
    $this->postBanState($serverToken, 'ban.unban', $unbanPayload)->assertOk()
        ->assertJsonPath('status', 'applied')
        ->assertJsonPath('state_version', 2);

    $this->postBanState($serverToken, 'ban.create', $banPayload)->assertOk()
        ->assertJsonPath('status', 'stale')
        ->assertJsonPath('state_version', 2)
        ->assertJsonPath('is_banned', false);

    $this->assertDatabaseCount(GamePlayerBan::tableName(), 1);
    $this->assertDatabaseHas(GamePlayerBan::tableName(), [
        'banned_player_id' => $banned->id,
        'unban_type' => 'manual',
    ]);
    $this->assertDatabaseHas('server_ban_states', [
        'server_id' => $serverToken->server_id,
        'banned_uuid' => strtolower($banned->uuid),
        'state_version' => 2,
        'is_banned' => false,
    ]);
});

it('allows an unban tombstone to arrive before an older ban', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $unbanPayload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'unbanned_at' => now()->toIso8601String(),
        'state_version' => 2,
    ];

    $this->postBanState($serverToken, 'ban.unban', $unbanPayload)->assertOk()
        ->assertJsonPath('status', 'applied');
    $this->postBanState($serverToken, 'ban.create', [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => 'delayed ban',
        'state_version' => 1,
    ])->assertOk()
        ->assertJsonPath('status', 'stale')
        ->assertJsonPath('is_banned', false);

    $this->assertDatabaseCount(GamePlayerBan::tableName(), 0);
    $this->assertDatabaseHas('server_ban_states', [
        'server_id' => $serverToken->server_id,
        'banned_uuid' => strtolower($banned->uuid),
        'state_version' => 2,
        'is_banned' => false,
    ]);
});

it('treats identical state versions as idempotent and conflicts on different payloads', function () {
    $serverToken = ServerToken::factory()->create();
    $payload = [
        'banned_uuid' => fake()->uuid(),
        'banned_alias' => fake()->userName(),
        'reason' => 'version conflict test',
        'state_version' => 1,
    ];

    $this->postBanState($serverToken, 'ban.create', $payload)
        ->assertOk()
        ->assertJsonPath('status', 'applied');
    $this->postBanState($serverToken, 'ban.create', $payload)
        ->assertOk()
        ->assertJsonPath('status', 'applied');
    $this->postBanState($serverToken, 'ban.create', [...$payload, 'reason' => 'different'])
        ->assertConflict();

    $this->assertDatabaseCount(GamePlayerBan::tableName(), 1);
    $this->assertDatabaseCount('server_ban_states', 1);
});

it('treats duplicate unbans as idempotent', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $payload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'unbanned_at' => now()->toIso8601String(),
        'state_version' => 2,
    ];

    $this->postBanState($serverToken, 'ban.unban', $payload)
        ->assertOk()
        ->assertJsonPath('status', 'applied');
    $this->postBanState($serverToken, 'ban.unban', $payload)
        ->assertOk()
        ->assertJsonPath('status', 'applied');

    $this->assertDatabaseCount(GamePlayerBan::tableName(), 0);
    $this->assertDatabaseCount('server_ban_states', 1);
});

it('keeps an admin unban when an older pending ban event arrives', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $banPayload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => 'pending ban',
        'created_at' => now()->toIso8601String(),
        'state_version' => 1,
    ];

    $this->postBanState($serverToken, 'ban.create', $banPayload)->assertJsonPath('status', 'applied');
    $ban = GamePlayerBan::query()->firstOrFail();

    app(PlayerBanService::class)->update(new UpdatePlayerBan(
        id: $ban->id,
        bannedUuid: new MinecraftUUID($banned->uuid),
        bannedAlias: $banned->alias,
        bannerUuid: null,
        bannerAlias: null,
        reason: $ban->reason ?? '',
        additionalInfo: $ban->additional_info,
        expiresAt: $ban->expires_at,
        createdAt: $ban->created_at,
        unbannedAt: now(),
        unbannerUuid: null,
        unbannerAlias: null,
        unbanType: UnbanType::MANUAL,
    ));

    $this->postBanState($serverToken, 'ban.create', $banPayload)
        ->assertOk()
        ->assertJsonPath('status', 'stale')
        ->assertJsonPath('is_banned', false);

    $this->assertDatabaseHas('server_ban_states', [
        'server_id' => $serverToken->server_id,
        'banned_uuid' => strtolower($banned->uuid),
        'is_banned' => false,
    ]);
    expect(GamePlayerBan::query()->firstOrFail()->unbanned_at)->not->toBeNull();
});

it('keeps an admin ban when an older PCBridge unban event arrives', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();

    app(PlayerBanService::class)->store(new CreatePlayerBan(
        bannedUuid: new MinecraftUUID($banned->uuid),
        bannedAlias: $banned->alias,
        bannerUuid: null,
        bannerAlias: null,
        reason: 'admin ban',
    ));
    $adminVersion = DB::table('server_ban_states')
        ->where('server_id', $serverToken->server_id)
        ->where('banned_uuid', strtolower($banned->uuid))
        ->value('state_version');

    $this->postBanState($serverToken, 'ban.unban', [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'unbanned_at' => now()->toIso8601String(),
        'state_version' => 1,
    ])->assertOk()
        ->assertJsonPath('status', 'stale')
        ->assertJsonPath('is_banned', true);

    expect($adminVersion)->toBeGreaterThan(1);
    expect(GamePlayerBan::query()->whereNull('unbanned_at')->exists())->toBeTrue();
    $this->assertDatabaseHas('server_ban_states', [
        'server_id' => $serverToken->server_id,
        'banned_uuid' => strtolower($banned->uuid),
        'state_version' => $adminVersion,
        'is_banned' => true,
    ]);
});

it('versions API ban updates and keeps tombstones after API deletion', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $banPayload = [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => 'API mutation',
        'created_at' => now()->toIso8601String(),
        'state_version' => 1,
    ];

    $this->postBanState($serverToken, 'ban.create', $banPayload)->assertJsonPath('status', 'applied');
    $ban = GamePlayerBan::query()->firstOrFail();
    $this->withServerToken($serverToken)
        ->put("http://api.localhost/v3/bans/uuid/{$ban->id}", [
            'banned_uuid' => $banned->uuid,
            'banned_alias' => $banned->alias,
            'reason' => 'API unban',
            'created_at' => now()->toIso8601String(),
            'unbanned_at' => now()->toIso8601String(),
            'unban_type' => 'manual',
        ])
        ->assertOk();

    $updateVersion = DB::table('server_ban_states')
        ->where('server_id', $serverToken->server_id)
        ->where('banned_uuid', strtolower($banned->uuid))
        ->value('state_version');
    expect($updateVersion)->toBeGreaterThan(1);

    $this->withServerToken($serverToken)
        ->deleteJson("http://api.localhost/v3/bans/uuid/{$ban->id}")
        ->assertOk();

    $deleteVersion = DB::table('server_ban_states')
        ->where('server_id', $serverToken->server_id)
        ->where('banned_uuid', strtolower($banned->uuid))
        ->value('state_version');
    expect($deleteVersion)->toBeGreaterThan($updateVersion);
    $this->assertDatabaseHas('server_ban_states', [
        'server_id' => $serverToken->server_id,
        'banned_uuid' => strtolower($banned->uuid),
        'is_banned' => false,
        'state_version' => $deleteVersion,
    ]);
});

it('versions both player states when an API update changes the banned UUID', function () {
    $serverToken = ServerToken::factory()->create();
    $banned = MinecraftPlayer::factory()->create();
    $replacement = MinecraftPlayer::factory()->make();
    $this->postBanState($serverToken, 'ban.create', [
        'banned_uuid' => $banned->uuid,
        'banned_alias' => $banned->alias,
        'reason' => 'UUID update',
        'created_at' => now()->toIso8601String(),
        'state_version' => 1,
    ])->assertJsonPath('status', 'applied');
    $ban = GamePlayerBan::query()->firstOrFail();

    $this->withServerToken($serverToken)
        ->put("http://api.localhost/v3/bans/uuid/{$ban->id}", [
            'banned_uuid' => $replacement->uuid,
            'banned_alias' => $replacement->alias,
            'reason' => 'UUID updated',
            'created_at' => now()->toIso8601String(),
        ])
        ->assertOk();

    $oldState = DB::table('server_ban_states')
        ->where('server_id', $serverToken->server_id)
        ->where('banned_uuid', strtolower($banned->uuid))
        ->first();
    $newState = DB::table('server_ban_states')
        ->where('server_id', $serverToken->server_id)
        ->where('banned_uuid', strtolower($replacement->uuid))
        ->first();

    expect((bool) $oldState->is_banned)->toBeFalse();
    expect($oldState->state_version)->toBeGreaterThan(1);
    expect((bool) $newState->is_banned)->toBeTrue();
    expect($newState->state_version)->toBeGreaterThan(1);
});
