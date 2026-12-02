<?php

use App\Models\CommandAudit;
use App\Models\CommandExecution;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use App\Models\ServerToken;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

it('stores valid events in batches without changing OP security auditing', function () {
    $player = MinecraftPlayer::factory()->create();
    $elevation = PlayerOpElevation::factory()->for($player, 'player')->create();
    $makeEvent = fn (array $overrides = []): array => array_replace([
        'id' => Str::uuid()->toString(),
        'player_uuid' => null,
        'elevation_id' => null,
        'actor_type' => 'player',
        'command_root' => 'say',
        'command_input' => 'say hello',
        'was_op' => false,
        'outcome' => 'success',
        'created_at' => now()->toIso8601String(),
    ], $overrides);
    Notification::fake();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [
                $makeEvent([
                    'player_uuid' => $player->uuid,
                    'elevation_id' => $elevation->id,
                    'world_uuid' => '123e4567-e89b-12d3-a456-426614174000',
                    'was_op' => true,
                    'outcome' => 'unknown',
                    'x' => 123.5,
                    'y' => 64,
                    'z' => -45.25,
                    'pitch' => 30,
                    'yaw' => 180,
                ]),
                $makeEvent(),
            ],
        ])
        ->assertOk()
        ->assertJsonPath('accepted', 2)
        ->assertJsonPath('duplicated', 0)
        ->assertJsonPath('rejected', 0);

    $this->assertDatabaseCount(CommandExecution::class, 2);
    $this->assertDatabaseHas(CommandExecution::class, [
        'elevation_id' => $elevation->id,
        'world_uuid' => '123e4567-e89b-12d3-a456-426614174000',
        'player_id' => $player->id,
        'was_op' => true,
        'outcome' => 'unknown',
        'x' => 123.5,
        'y' => 64.0,
        'z' => -45.25,
        'pitch' => 30.0,
        'yaw' => 180.0,
    ]);
    expect(CommandExecution::query()->where('elevation_id', $elevation->id)->firstOrFail()->player->is($player))->toBeTrue();
    $this->assertDatabaseCount(CommandAudit::class, 0);
    Notification::assertNothingSent();
});

it('returns 401 when command events are submitted without a server token', function () {
    $this->postJson('http://api.localhost/v3/server/audit/command-executions', [
        'events' => [],
    ])->assertUnauthorized();
});

it('rejects malformed events in the entire batch', function () {
    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [
                [
                    'id' => Str::uuid()->toString(),
                    'player_uuid' => null,
                    'elevation_id' => null,
                    'actor_type' => 'player',
                    'command_root' => 'say',
                    'command_input' => null,
                    'was_op' => false,
                    'outcome' => null,
                    'created_at' => now()->toIso8601String(),
                ],
                [
                    'id' => 'not-a-uuid',
                    'player_uuid' => 'invalid',
                    'actor_type' => 'plugin',
                    'command_root' => 'say',
                    'was_op' => 'perhaps',
                    'outcome' => 'ignored',
                    'created_at' => 'not-a-date',
                    'world_uuid' => 'not-a-uuid',
                    'x' => 'not-a-coordinate',
                    'pitch' => 'not-an-angle',
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('duplicated', 0)
        ->assertJsonPath('rejected', 2)
        ->assertJsonValidationErrors([
            'events.1.id',
            'events.1.player_uuid',
            'events.1.actor_type',
            'events.1.was_op',
            'events.1.outcome',
            'events.1.created_at',
            'events.1.world_uuid',
            'events.1.x',
            'events.1.pitch',
        ]);

    $this->assertDatabaseCount(CommandExecution::class, 0);
});

it('stores an event with no PIM elevation association', function () {
    $eventId = Str::uuid()->toString();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [[
                'id' => $eventId,
                'player_uuid' => null,
                'elevation_id' => null,
                'actor_type' => 'console',
                'command_root' => 'list',
                'command_input' => null,
                'was_op' => false,
                'outcome' => null,
                'created_at' => now()->toIso8601String(),
            ]],
        ])
        ->assertOk()
        ->assertJsonPath('accepted', 1);

    $this->assertDatabaseHas(CommandExecution::class, [
        'id' => $eventId,
        'player_id' => null,
        'elevation_id' => null,
    ]);
});

it('counts repeated event UUIDs as duplicates', function () {
    $eventId = Str::uuid()->toString();
    $serverToken = ServerToken::factory()->create();
    $event = [
        'id' => $eventId,
        'player_uuid' => null,
        'elevation_id' => null,
        'actor_type' => 'player',
        'command_root' => 'say',
        'command_input' => 'say once',
        'was_op' => false,
        'outcome' => 'success',
        'created_at' => now()->toIso8601String(),
    ];

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [$event],
        ])
        ->assertOk()
        ->assertJsonPath('accepted', 1)
        ->assertJsonPath('duplicated', 0)
        ->assertJsonPath('rejected', 0);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [$event, $event],
        ])
        ->assertOk()
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('duplicated', 2)
        ->assertJsonPath('rejected', 0);

    $this->assertDatabaseCount(CommandExecution::class, 1);
});

it('rejects a command event ID reused with different content', function () {
    $serverToken = ServerToken::factory()->create();
    $event = [
        'id' => Str::uuid()->toString(),
        'player_uuid' => null,
        'elevation_id' => null,
        'actor_type' => 'player',
        'command_root' => 'say',
        'command_input' => 'say original',
        'was_op' => false,
        'outcome' => 'success',
        'created_at' => now()->toIso8601String(),
    ];

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [$event],
        ])
        ->assertOk();

    $event['command_input'] = 'say changed';
    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [$event],
        ])
        ->assertStatus(409);

    $this->assertDatabaseCount(CommandExecution::class, 1);
});

it('rejects an unknown elevation reference', function () {
    $player = MinecraftPlayer::factory()->create();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [[
                'id' => Str::uuid()->toString(),
                'player_uuid' => $player->uuid,
                'elevation_id' => 999999,
                'actor_type' => 'player',
                'command_root' => 'say',
                'command_input' => null,
                'was_op' => true,
                'outcome' => 'success',
                'created_at' => now()->toIso8601String(),
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('rejected', 1)
        ->assertJsonValidationErrors('events.0.elevation_id');

    $this->assertDatabaseCount(CommandExecution::class, 0);
});

it('rejects an elevation that belongs to a different player', function () {
    $player = MinecraftPlayer::factory()->create();
    $otherPlayer = MinecraftPlayer::factory()->create();
    $elevation = PlayerOpElevation::factory()->for($otherPlayer, 'player')->create();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/command-executions', [
            'events' => [[
                'id' => Str::uuid()->toString(),
                'player_uuid' => $player->uuid,
                'elevation_id' => $elevation->id,
                'actor_type' => 'player',
                'command_root' => 'say',
                'command_input' => null,
                'was_op' => true,
                'outcome' => 'success',
                'created_at' => now()->toIso8601String(),
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('rejected', 1)
        ->assertJsonValidationErrors('events.0.elevation_id');

    $this->assertDatabaseCount(CommandExecution::class, 0);
});

it('replays command events after their elevation changes owner', function () {
    $player = MinecraftPlayer::factory()->create();
    $otherPlayer = MinecraftPlayer::factory()->create();
    $elevation = PlayerOpElevation::factory()->for($player, 'player')->create();
    $serverToken = ServerToken::factory()->create();
    $event = [
        'id' => Str::uuid()->toString(),
        'player_uuid' => $player->uuid,
        'elevation_id' => $elevation->id,
        'actor_type' => 'player',
        'command_root' => 'say',
        'command_input' => 'say replay',
        'was_op' => true,
        'outcome' => 'success',
        'created_at' => now()->toIso8601String(),
    ];

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', ['events' => [$event]])
        ->assertOk()
        ->assertJsonPath('accepted', 1);
    $elevation->update(['player_id' => $otherPlayer->id]);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/command-executions', ['events' => [$event]])
        ->assertOk()
        ->assertJsonPath('accepted', 0)
        ->assertJsonPath('duplicated', 1)
        ->assertJsonPath('rejected', 0);

    $this->assertDatabaseCount(CommandExecution::class, 1);
});
