<?php

use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerKill;
use App\Models\MinecraftPlayerWorldTime;
use App\Models\ServerToken;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

describe('player kill ingestion', function () {
    it('requires a server token', function () {
        $this->postJson('http://api.localhost/v3/server/stats/kills', ['kills' => []])
            ->assertUnauthorized();
    });

    it('requires an event envelope', function () {
        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/kills', [
                'kills' => [[
                    'event_id' => (string) Str::uuid(),
                    'attacker_uuid' => (string) Str::uuid(),
                    'victim_uuid' => (string) Str::uuid(),
                    'killed_at' => now()->toIso8601String(),
                ]],
            ])
            ->assertInvalid(['event_id', 'event_type', 'payload']);
    });

    it('stores authorized kills with and without a weapon', function () {
        $attacker = MinecraftPlayer::factory()->create();
        $victim = MinecraftPlayer::factory()->create();
        $killedAt = now()->subMinute();

        foreach ([
            [
                'attacker_uuid' => $attacker->uuid,
                'victim_uuid' => $victim->uuid,
                'weapon' => 'minecraft:diamond_sword',
                'killed_at' => $killedAt->toIso8601String(),
            ],
            [
                'attacker_uuid' => $attacker->uuid,
                'victim_uuid' => $victim->uuid,
                'killed_at' => $killedAt->toIso8601String(),
            ],
        ] as $payload) {
            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/stats/kills', [
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'minecraft.player_kill',
                    'payload' => $payload,
                ])
                ->assertNoContent();
        }

        expect(MinecraftPlayerKill::query()->count())->toBe(2);
        $storedKill = MinecraftPlayerKill::query()->first();
        expect($storedKill->player_id)->toBe($attacker->id);
        expect($storedKill->victim_player_id)->toBe($victim->id);
        expect($storedKill->weapon)->toBe('minecraft:diamond_sword');
        expect($storedKill->killed_at->toDateTimeString())->toBe($killedAt->toDateTimeString());
        expect(MinecraftPlayerKill::query()->latest('id')->first()->weapon)->toBeNull();
    });

    it('rejects invalid identifiers, timestamps, and unknown player records atomically', function () {
        $attacker = MinecraftPlayer::factory()->create();
        $victim = MinecraftPlayer::factory()->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/kills', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_kill',
                'payload' => [
                    'attacker_uuid' => 'invalid',
                    'victim_uuid' => $victim->uuid,
                    'killed_at' => 'not-a-timestamp',
                ],
            ])
            ->assertUnprocessable();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/kills', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_kill',
                'payload' => [
                    'attacker_uuid' => $attacker->uuid,
                    'victim_uuid' => Str::uuid()->toString(),
                    'killed_at' => now()->toIso8601String(),
                ],
            ])
            ->assertUnprocessable();

        expect(MinecraftPlayerKill::query()->count())->toBe(0);
    });

    it('rejects invalid weapons and does not partially insert a batch', function () {
        $attacker = MinecraftPlayer::factory()->create();
        $victim = MinecraftPlayer::factory()->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/kills', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_kill',
                'payload' => [
                    'attacker_uuid' => $attacker->uuid,
                    'victim_uuid' => $victim->uuid,
                    'weapon' => str_repeat('x', 101),
                    'killed_at' => now()->toIso8601String(),
                ],
            ])
            ->assertUnprocessable();

        expect(MinecraftPlayerKill::query()->count())->toBe(0);
    });

    it('does not accept legacy kill batches', function () {
        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/kills', [
                'kills' => [
                    [
                        'event_id' => (string) Str::uuid(),
                        'attacker_uuid' => (string) Str::uuid(),
                        'victim_uuid' => (string) Str::uuid(),
                        'killed_at' => now()->toIso8601String(),
                    ],
                    [
                        'event_id' => (string) Str::uuid(),
                        'attacker_uuid' => (string) Str::uuid(),
                        'victim_uuid' => (string) Str::uuid(),
                        'killed_at' => now()->toIso8601String(),
                    ],
                ],
            ])
            ->assertInvalid(['event_id', 'event_type', 'payload']);

        expect(MinecraftPlayerKill::query()->count())->toBe(0);
    });

    it('does not duplicate a kill when the same event is retried', function () {
        $attacker = MinecraftPlayer::factory()->create();
        $victim = MinecraftPlayer::factory()->create();
        $serverToken = ServerToken::factory()->create();
        $eventId = (string) Str::uuid();
        $event = [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_kill',
            'payload' => [
                'attacker_uuid' => $attacker->uuid,
                'victim_uuid' => $victim->uuid,
                'weapon' => null,
                'killed_at' => now()->toIso8601String(),
            ],
        ];

        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/kills', $event)
            ->assertNoContent();
        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/kills', $event)
            ->assertNoContent();

        expect(MinecraftPlayerKill::query()->where('event_id', $eventId)->count())->toBe(1);
    });

    it('replays kill events after a referenced player UUID changes', function () {
        $attacker = MinecraftPlayer::factory()->create();
        $victim = MinecraftPlayer::factory()->create();
        $serverToken = ServerToken::factory()->create();
        $eventId = (string) Str::uuid();
        $event = [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_kill',
            'payload' => [
                'attacker_uuid' => $attacker->uuid,
                'victim_uuid' => $victim->uuid,
                'weapon' => null,
                'killed_at' => now()->toIso8601String(),
            ],
        ];

        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/kills', $event)
            ->assertNoContent();
        $victim->update(['uuid' => Str::uuid()->toString()]);
        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/kills', $event)
            ->assertNoContent();

        expect(MinecraftPlayerKill::query()->where('event_id', $eventId)->count())->toBe(1);
    });
});

describe('player world-time ingestion', function () {
    it('requires a server token', function () {
        $this->postJson('http://api.localhost/v3/server/stats/world-times', ['increments' => []])
            ->assertUnauthorized();
    });

    it('locks player rows during the initial lookup', function () {
        $player = MinecraftPlayer::factory()->create();
        $playerQueries = [];

        DB::listen(function (QueryExecuted $query) use (&$playerQueries): void {
            $sql = strtolower($query->sql);

            if (str_starts_with($sql, 'select') && str_contains($sql, ' from `players`')) {
                $playerQueries[] = $sql;
            }
        });

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/world-times', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_world_time',
                'payload' => [
                    'increments' => [[
                        'player_uuid' => $player->uuid,
                        'world_uuid' => (string) Str::uuid(),
                        'game_mode' => 'survival',
                        'duration_seconds' => 5,
                    ]],
                ],
            ])
            ->assertNoContent();

        expect($playerQueries)->toHaveCount(1);
        expect($playerQueries[0])->toContain('for update');
    });

    it('increments the correct mode counters without replacing existing totals', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();
        $worldTime = MinecraftPlayerWorldTime::factory()->create([
            'player_id' => $player->id,
            'world_uuid' => $worldUuid,
            'survival_time' => 80,
            'creative_time' => 30,
            'adventure_time' => 40,
            'spectator_time' => 50,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/world-times', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_world_time',
                'payload' => [
                    'increments' => [
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => 5],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'creative', 'duration_seconds' => 6],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'adventure', 'duration_seconds' => 7],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'spectator', 'duration_seconds' => 8],
                    ],
                ],
            ])
            ->assertNoContent();

        expect($worldTime->refresh()->only([
            'survival_time',
            'creative_time',
            'adventure_time',
            'spectator_time',
        ]))->toBe([
            'survival_time' => 85,
            'creative_time' => 36,
            'adventure_time' => 47,
            'spectator_time' => 58,
        ]);
    });

    it('batches repeated player-world increments into a single lookup and update', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();
        $worldTime = MinecraftPlayerWorldTime::factory()->create([
            'player_id' => $player->id,
            'world_uuid' => $worldUuid,
            'survival_time' => 0,
            'creative_time' => 0,
        ]);
        $worldTimeQueries = [];

        DB::listen(function (QueryExecuted $query) use (&$worldTimeQueries): void {
            if (str_contains(strtolower($query->sql), 'minecraft_player_world_times')) {
                $worldTimeQueries[] = strtolower(ltrim($query->sql));
            }
        });

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/world-times', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_world_time',
                'payload' => [
                    'increments' => [
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => 5],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'creative', 'duration_seconds' => 6],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => 7],
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'creative', 'duration_seconds' => 2],
                    ],
                ],
            ])
            ->assertNoContent();

        expect(collect($worldTimeQueries)->filter(fn (string $sql): bool => str_starts_with($sql, 'select'))->count())->toBe(1);
        expect(collect($worldTimeQueries)->filter(fn (string $sql): bool => str_starts_with($sql, 'update'))->count())->toBe(1);
        expect($worldTime->refresh()->only(['survival_time', 'creative_time']))->toBe([
            'survival_time' => 12,
            'creative_time' => 8,
        ]);
    });

    it('requires an event envelope', function () {
        $player = MinecraftPlayer::factory()->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/world-times', [
                'increments' => [[
                    'player_uuid' => $player->uuid,
                    'world_uuid' => (string) Str::uuid(),
                    'game_mode' => 'survival',
                    'duration_seconds' => 5,
                ]],
            ])
            ->assertInvalid(['event_id', 'event_type', 'payload']);
    });

    it('does not apply the same world-time event twice', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $serverToken = ServerToken::factory()->create();
        $payload = [
            'increments' => [[
                'player_uuid' => $player->uuid,
                'world_uuid' => $worldUuid,
                'game_mode' => 'survival',
                'duration_seconds' => 5,
            ]],
        ];
        $envelope = [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_world_time',
            'payload' => $payload,
        ];

        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats/world-times', $envelope)
            ->assertNoContent();
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats/world-times', $envelope)
            ->assertNoContent();

        expect(MinecraftPlayerWorldTime::query()
            ->where('player_id', $player->id)
            ->where('world_uuid', $worldUuid)
            ->value('survival_time'))->toBe(5);
        expect(DB::table('server_event_receipts')
            ->where('event_type', 'minecraft.player_world_time')
            ->where('event_id', $eventId)
            ->count())->toBe(1);
    });

    it('replays world-time events after the referenced player UUID changes', function () {
        $player = MinecraftPlayer::factory()->create();
        $serverToken = ServerToken::factory()->create();
        $eventId = (string) Str::uuid();
        $envelope = [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_world_time',
            'payload' => [
                'increments' => [[
                    'player_uuid' => $player->uuid,
                    'world_uuid' => (string) Str::uuid(),
                    'game_mode' => 'survival',
                    'duration_seconds' => 5,
                ]],
            ],
        ];

        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/world-times', $envelope)
            ->assertNoContent();
        $player->update(['uuid' => Str::uuid()->toString()]);
        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats/world-times', $envelope)
            ->assertNoContent();

        expect(DB::table('server_event_receipts')
            ->where('event_type', 'minecraft.player_world_time')
            ->where('event_id', $eventId)
            ->count())->toBe(1);
        expect(MinecraftPlayerWorldTime::query()->value('survival_time'))->toBe(5);
    });

    it('rejects a world-time event ID reused with a different payload', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $serverToken = ServerToken::factory()->create();
        $makeEnvelope = fn (int $duration): array => [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_world_time',
            'payload' => [
                'increments' => [[
                    'player_uuid' => $player->uuid,
                    'world_uuid' => $worldUuid,
                    'game_mode' => 'survival',
                    'duration_seconds' => $duration,
                ]],
            ],
        ];

        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats/world-times', $makeEnvelope(5))
            ->assertNoContent();
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats/world-times', $makeEnvelope(6))
            ->assertStatus(409);

        expect(MinecraftPlayerWorldTime::query()
            ->where('player_id', $player->id)
            ->where('world_uuid', $worldUuid)
            ->value('survival_time'))->toBe(5);
    });

    it('rejects invalid modes, negative durations, and unknown player records', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();

        foreach ([
            ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'hardcore', 'duration_seconds' => 1],
            ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => -1],
            ['player_uuid' => Str::uuid()->toString(), 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => 1],
        ] as $increment) {
            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/stats/world-times', [
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'minecraft.player_world_time',
                    'payload' => ['increments' => [$increment]],
                ])
                ->assertUnprocessable();
        }

        expect(MinecraftPlayerWorldTime::query()->count())->toBe(0);
    });

    it('rejects a malformed batch before applying any increments', function () {
        $player = MinecraftPlayer::factory()->create();
        $worldUuid = (string) Str::uuid();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats/world-times', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_world_time',
                'payload' => [
                    'increments' => [
                        ['player_uuid' => $player->uuid, 'world_uuid' => $worldUuid, 'game_mode' => 'survival', 'duration_seconds' => 10],
                        ['player_uuid' => $player->uuid, 'world_uuid' => 'invalid', 'game_mode' => 'creative', 'duration_seconds' => 20],
                    ],
                ],
            ])
            ->assertUnprocessable();

        expect(MinecraftPlayerWorldTime::query()->count())->toBe(0);
    });
});
